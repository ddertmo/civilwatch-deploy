<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When a report was handed to its office: the start of the office's target
 * time (overdue reports, average days to resolve).
 *
 * Existing reports get the time of their 'Assigned to Office' activity, or the
 * submission time when that was not logged. updated_at is set to itself
 * because the column is ON UPDATE CURRENT_TIMESTAMP and would change otherwise.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('citizen_reports', 'assigned_at')) {
            return;
        }

        Schema::table('citizen_reports', function (Blueprint $table) {
            $table->timestamp('assigned_at')->nullable()->after('assigned_office_id');
        });

        DB::statement(<<<'SQL'
            UPDATE citizen_reports
            SET updated_at = updated_at,
                assigned_at = COALESCE(
                    (SELECT MIN(a.created_at) FROM report_activities a
                     WHERE a.citizen_report_id = citizen_reports.id AND a.status = 'Assigned to Office'),
                    created_at)
            WHERE assigned_office_id IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        if (Schema::hasColumn('citizen_reports', 'assigned_at')) {
            Schema::table('citizen_reports', fn (Blueprint $table) => $table->dropColumn('assigned_at'));
        }
    }
};

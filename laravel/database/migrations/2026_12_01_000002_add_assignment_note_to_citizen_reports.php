<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The admin's instructions for the assigned office. Internal: never part of
 * CitizenReport::toApiArray(), which the citizen app receives.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('citizen_reports', 'assignment_note')) {
            Schema::table('citizen_reports', function (Blueprint $table) {
                $table->string('assignment_note', 500)->nullable()->after('assigned_office_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('citizen_reports', 'assignment_note')) {
            Schema::table('citizen_reports', fn (Blueprint $table) => $table->dropColumn('assignment_note'));
        }
    }
};

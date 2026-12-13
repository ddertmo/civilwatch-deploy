<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The 'Rejected' and 'Approved' status migrations (2026_10_06, 2026_10_08)
     * only widen the MySQL ENUM. On SQLite the column kept its original
     * CHECK list, so approving or rejecting a report failed there. The
     * portable folder (START-CIVILWATCH.bat) runs on SQLite, so give SQLite
     * the same list MySQL has. MySQL/MariaDB: nothing to do.
     */
    public function up(): void
    {
        if (! Schema::hasTable('citizen_reports') || DB::getDriverName() !== 'sqlite') {
            return;
        }

        Schema::table('citizen_reports', function (Blueprint $table) {
            $table->enum('status', [
                'Submitted',
                'Pending Validation',
                'Approved',
                'Assigned to Office',
                'In Progress',
                'Resolved',
                'Rejected',
            ])->default('Submitted')->change();
        });
    }

    public function down(): void
    {
        // Narrowing again would fail on existing Approved/Rejected rows.
    }
};

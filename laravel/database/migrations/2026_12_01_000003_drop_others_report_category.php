<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reports have two categories: Infrastructure (CEO) and Environment (CENRO).
 * 'Others' was never offered by the app and belongs to no office.
 *
 * A migration must never delete or relabel someone's reports, so a database
 * that still holds 'Others' reports keeps the old column. The API refuses new
 * ones either way (CitizenReport::CATEGORIES).
 */
return new class extends Migration
{
    public function up(): void
    {
        if ($this->supported() && ! DB::table('citizen_reports')->where('category', 'Others')->exists()) {
            DB::statement("ALTER TABLE citizen_reports MODIFY category ENUM('Infrastructure','Environment') NOT NULL");
        }
    }

    public function down(): void
    {
        if ($this->supported()) {
            DB::statement("ALTER TABLE citizen_reports MODIFY category ENUM('Infrastructure','Environment','Others') NOT NULL");
        }
    }

    /** MODIFY … ENUM is MySQL/MariaDB-only (the tests run on SQLite). */
    private function supported(): bool
    {
        return Schema::hasTable('citizen_reports') && in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }
};

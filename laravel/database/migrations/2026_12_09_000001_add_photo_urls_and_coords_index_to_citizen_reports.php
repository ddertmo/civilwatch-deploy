<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add nullable photo_urls (JSON array supporting up to 3 citizen report
 * images alongside photo_url) and a composite coordinate index (lat, lng)
 * so bounding-box proximity queries for nearby/duplicate detection stay fast.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('citizen_reports')) {
            return;
        }

        if (! Schema::hasColumn('citizen_reports', 'photo_urls')) {
            Schema::table('citizen_reports', function (Blueprint $table) {
                $table->text('photo_urls')->nullable();
            });
        }

        if (! Schema::hasIndex('citizen_reports', 'cr_coords_idx')) {
            Schema::table('citizen_reports', function (Blueprint $table) {
                $table->index(['lat', 'lng'], 'cr_coords_idx');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('citizen_reports')) {
            return;
        }

        if (Schema::hasIndex('citizen_reports', 'cr_coords_idx')) {
            Schema::table('citizen_reports', function (Blueprint $table) {
                $table->dropIndex('cr_coords_idx');
            });
        }

        if (Schema::hasColumn('citizen_reports', 'photo_urls')) {
            Schema::table('citizen_reports', function (Blueprint $table) {
                $table->dropColumn('photo_urls');
            });
        }
    }
};

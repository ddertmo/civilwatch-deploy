<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('citizen_reports', function (Blueprint $table) {
            // Add Urgent to the priority enum
            if (Schema::hasColumn('citizen_reports', 'priority')) {
                // Modify enum to include Urgent
                $table->enum('priority', ['Low', 'Medium', 'High', 'Urgent'])
                    ->default('Medium')
                    ->change();
            }
            // Condition tags as a JSON column (array of strings)
            if (! Schema::hasColumn('citizen_reports', 'condition_tags')) {
                $table->json('condition_tags')->nullable()->after('priority');
            }
        });
    }

    public function down(): void
    {
        Schema::table('citizen_reports', function (Blueprint $table) {
            if (Schema::hasColumn('citizen_reports', 'condition_tags')) {
                $table->dropColumn('condition_tags');
            }
            if (Schema::hasColumn('citizen_reports', 'priority')) {
                $table->enum('priority', ['Low', 'Medium', 'High'])
                    ->default('Medium')
                    ->change();
            }
        });
    }
};

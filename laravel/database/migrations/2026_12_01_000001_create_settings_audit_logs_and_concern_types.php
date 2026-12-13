<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Storage behind the Settings page, the system logs and the office "after"
 * photo. Every step is guarded, like the other migrations, so it can run on a
 * database restored from civilwatch_FINAL.sql.
 */
return new class extends Migration
{
    /** The list the Flutter app shipped with, so nothing changes on upgrade. */
    private const CONCERNS = [
        ['Infrastructure', 'Road Repair', 'Potholes, damaged road surface needing repair'],
        ['Infrastructure', 'Road Graveling', 'Unpaved or gravel road needs improvement'],
        ['Infrastructure', 'Streetlight / Light Pole Concern', 'Broken, flickering, or missing streetlight'],
        ['Infrastructure', 'Blocked Canal', 'Canal blocked by debris or sediment'],
        ['Infrastructure', 'Others', 'Other infrastructure concerns not listed above'],
        ['Environment', 'Illegal Dumping', 'Waste illegally dumped in public areas'],
        ['Environment', 'Garbage Collection', 'Missed or irregular garbage collection schedule'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            Schema::create('settings', function (Blueprint $table) {
                $table->string('key', 60)->primary();
                $table->text('value');
            });
        }

        if (! Schema::hasTable('audit_logs')) {
            Schema::create('audit_logs', function (Blueprint $table) {
                $table->id();
                // No foreign key: a log entry must outlive the account it names.
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('user_name', 120);
                $table->string('role', 30)->nullable();
                $table->string('action', 30)->index();
                $table->string('details', 500);
                $table->string('ip', 45)->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }

        if (! Schema::hasTable('concern_types')) {
            Schema::create('concern_types', function (Blueprint $table) {
                $table->id();
                $table->enum('category', ['Infrastructure', 'Environment']);
                $table->string('name', 100);
                $table->string('description', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
                $table->unique(['category', 'name']);
            });

            foreach (self::CONCERNS as $i => [$category, $name, $description]) {
                DB::table('concern_types')->insert([
                    'category' => $category, 'name' => $name, 'description' => $description,
                    'is_active' => true, 'sort_order' => $i, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        if (! Schema::hasColumn('citizen_reports', 'after_photo_url')) {
            Schema::table('citizen_reports', function (Blueprint $table) {
                $table->string('after_photo_url', 500)->nullable()->after('photo_url');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('concern_types');

        if (Schema::hasColumn('citizen_reports', 'after_photo_url')) {
            Schema::table('citizen_reports', fn (Blueprint $table) => $table->dropColumn('after_photo_url'));
        }
    }
};

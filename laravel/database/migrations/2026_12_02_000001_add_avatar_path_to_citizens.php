<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A citizen's own profile photo (public disk, profile-photos/). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('citizens', 'avatar_path')) {
            Schema::table('citizens', function (Blueprint $table) {
                $table->string('avatar_path')->nullable()->after('province');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('citizens', 'avatar_path')) {
            Schema::table('citizens', fn (Blueprint $table) => $table->dropColumn('avatar_path'));
        }
    }
};

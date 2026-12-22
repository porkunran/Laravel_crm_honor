<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Lets the seeder recognise a location after an admin renames or moves it. */
    public function up(): void
    {
        Schema::table('localities', function (Blueprint $table) {
            $table->string('system_key', 100)->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('localities', function (Blueprint $table) {
            $table->dropUnique(['system_key']);
            $table->dropColumn('system_key');
        });
    }
};

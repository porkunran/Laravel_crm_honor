<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->json('old_names')->nullable()->after('mapping'); // what the old CRM's statuses, people and so on are here
            $table->date('review_on')->nullable()->after('starts_timer'); // when old open leads without a next date are due
        });

        // Remembered for the next file.
        Schema::table('import_mappings', fn (Blueprint $table) => $table->json('old_names')->nullable()->after('mapping'));

        // From the old CRM: we don't know how fast they were called or how often.
        Schema::table('leads', fn (Blueprint $table) => $table->boolean('is_history')->default(false)->after('project_unknown'));
    }

    public function down(): void
    {
        Schema::table('leads', fn (Blueprint $table) => $table->dropColumn('is_history'));
        Schema::table('import_mappings', fn (Blueprint $table) => $table->dropColumn('old_names'));
        Schema::table('imports', fn (Blueprint $table) => $table->dropColumn(['old_names', 'review_on']));
    }
};

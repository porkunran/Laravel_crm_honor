<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Done today" on the Follow-ups page read every follow-up ever done. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('follow_ups', fn (Blueprint $table) => $table->index(['status', 'closed_at']));
    }

    public function down(): void
    {
        Schema::table('follow_ups', fn (Blueprint $table) => $table->dropIndex(['status', 'closed_at']));
    }
};

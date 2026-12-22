<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_project_matches', function (Blueprint $table) {
            $table->timestamp('notified_at')->nullable(); // the owner is told once, whatever happens to the score later
            $table->timestamp('seen_at')->nullable(); // the pop-up was closed
            $table->timestamp('snoozed_until')->nullable(); // "Remind me tomorrow"
            $table->timestamp('remind_at')->nullable(); // no reply by then: check back
            $table->timestamp('reminded_at')->nullable();

            $table->index(['customer_id', 'project_id', 'status'], 'matches_customer_project_index');
            $table->index(['status', 'notified_at'], 'matches_waiting_index');
        });
    }

    public function down(): void
    {
        // MySQL uses the longer index for the customer key, so that key needs its own one back first.
        Schema::table('customer_project_matches', fn (Blueprint $table) => $table->index('customer_id', 'customer_project_matches_customer_id_foreign_key'));
        Schema::table('customer_project_matches', function (Blueprint $table) {
            $table->dropIndex('matches_customer_project_index');
            $table->dropIndex('matches_waiting_index');
            $table->dropColumn(['notified_at', 'seen_at', 'snoozed_until', 'remind_at', 'reminded_at']);
        });
    }
};

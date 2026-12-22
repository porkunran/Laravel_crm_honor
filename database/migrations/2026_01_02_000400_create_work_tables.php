<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('previous_id')->nullable()->constrained('follow_ups')->restrictOnDelete();
            $table->string('type', 30);
            $table->string('title', 150);
            $table->timestamp('due_at');
            $table->string('status', 20)->default('open');
            $table->unsignedSmallInteger('move_count')->default(0);
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('outcome')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('overdue_alerted_at')->nullable();
            $table->timestamp('overdue_escalated_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // An open lead has one next action, never two.
            $table->unsignedBigInteger('open_lead_id')->nullable()
                ->virtualAs("if(`status` = 'open' and `deleted_at` is null, `lead_id`, null)")->unique();

            $table->index(['assigned_to', 'status', 'due_at']);
            $table->index(['status', 'due_at']);
            $table->index(['closed_by', 'closed_at']);
        });

        // The customer's timeline. Rows are only ever added.
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete(); // null = the CRM itself
            $table->string('type', 30);
            $table->string('title', 200);
            $table->string('chip', 100)->nullable();
            $table->text('body')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('occurred_at');

            $table->index(['customer_id', 'occurred_at']);
            $table->index(['lead_id', 'occurred_at']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['notifiable_id', 'read_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('activities');
        Schema::dropIfExists('follow_ups');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete(); // null = "Any project" lead
            $table->foreignId('follow_up_id')->nullable()->constrained()->restrictOnDelete(); // the next action that stands for it
            $table->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('scheduled_at')->index();
            $table->string('status', 20)->default('scheduled');
            $table->unsignedTinyInteger('visitors')->default(1);
            $table->string('pickup', 20)->default('own'); // own = comes on their own, cab = we send one
            $table->string('pickup_address')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->decimal('check_in_latitude', 9, 6)->nullable();
            $table->decimal('check_in_longitude', 9, 6)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('close_note', 500)->nullable();
            $table->timestamp('day_reminder_at')->nullable();
            $table->timestamp('hours_reminder_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // A lead has one visit ahead of it, matching its one next action.
            $table->unsignedBigInteger('open_lead_id')->nullable()
                ->virtualAs("if(`status` = 'scheduled' and `deleted_at` is null, `lead_id`, null)")->unique();

            $table->index(['status', 'scheduled_at']);
            $table->index(['assigned_to', 'scheduled_at']);
            $table->index(['project_id', 'scheduled_at']);
        });

        Schema::create('visit_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_visit_id')->unique()->constrained()->restrictOnDelete();
            $table->string('interest', 10);
            $table->string('liked', 500)->nullable();
            $table->foreignId('decision_maker_id')->nullable()->constrained('master_data_options')->restrictOnDelete();
            $table->boolean('needs_loan')->nullable(); // null = not asked
            $table->unsignedBigInteger('loan_amount')->nullable();
            $table->string('next_step', 20);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('objection_visit_feedback', function (Blueprint $table) {
            $table->foreignId('visit_feedback_id')->constrained('visit_feedback')->cascadeOnDelete();
            $table->foreignId('objection_id')->constrained('master_data_options')->restrictOnDelete();
            $table->primary(['visit_feedback_id', 'objection_id']);
        });

        Schema::create('unit_visit_feedback', function (Blueprint $table) {
            $table->foreignId('visit_feedback_id')->constrained('visit_feedback')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->primary(['visit_feedback_id', 'unit_id']);
        });
    }

    public function down(): void
    {
        foreach (['unit_visit_feedback', 'objection_visit_feedback', 'visit_feedback', 'site_visits'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete(); // null = "Any / not sure"
            $table->foreignId('requirement_id')->nullable()->constrained('customer_requirements')->restrictOnDelete();
            $table->foreignId('previous_lead_id')->nullable()->constrained('leads')->restrictOnDelete();
            $table->foreignId('source_id')->constrained('lead_sources')->restrictOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('stage_id')->constrained('master_data_options')->restrictOnDelete();
            $table->foreignId('call_status_id')->nullable()->constrained('master_data_options')->restrictOnDelete();
            $table->unsignedTinyInteger('missed_calls')->default(0);
            $table->boolean('is_high_priority')->default(false);
            $table->text('message')->nullable();
            $table->timestamp('stage_changed_at')->nullable();
            $table->timestamp('first_response_due_at')->nullable();
            $table->timestamp('first_response_escalates_at')->nullable();
            $table->timestamp('first_response_alerted_at')->nullable();
            $table->timestamp('first_response_escalated_at')->nullable();
            $table->timestamp('first_contacted_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_from_stage_id')->nullable()->constrained('master_data_options')->restrictOnDelete();
            $table->foreignId('lost_reason_id')->nullable()->constrained('master_data_options')->restrictOnDelete();
            $table->foreignId('disqualify_reason_id')->nullable()->constrained('master_data_options')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // One open lead per customer per project, whatever two people save at the same moment.
            $table->string('open_key', 50)->nullable()
                ->virtualAs("if(`closed_at` is null and `deleted_at` is null, concat(`customer_id`, ':', ifnull(`project_id`, 0)), null)")->unique();

            $table->index(['owner_id', 'closed_at', 'stage_id']);
            $table->index(['closed_at', 'last_activity_at']);
            $table->index(['first_contacted_at', 'closed_at', 'first_response_due_at'], 'leads_first_response_index');
        });

        Schema::create('lead_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_stage_id')->nullable()->constrained('master_data_options')->restrictOnDelete();
            $table->foreignId('to_stage_id')->constrained('master_data_options')->restrictOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->index();
        });

        Schema::create('lead_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('rule', 30);
            $table->timestamp('created_at')->index();
        });

        // Basic for now: units, applicants, payments and loans are added in Milestone 3.
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('booked_by')->constrained('users')->restrictOnDelete();
            $table->string('unit_label', 50);
            $table->unsignedBigInteger('agreement_value');
            $table->unsignedBigInteger('booking_amount');
            $table->date('booked_on')->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('saved_filters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->json('filters');
            $table->timestamps();

            $table->unique(['user_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_filters');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('lead_assignments');
        Schema::dropIfExists('lead_status_history');
        Schema::dropIfExists('leads');
    }
};

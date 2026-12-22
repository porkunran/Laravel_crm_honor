<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained('lead_sources')->restrictOnDelete();
            $table->string('name', 150);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['source_id', 'name']);
        });

        Schema::create('campaign_spend', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->restrictOnDelete();
            $table->date('month'); // always the 1st
            $table->unsignedBigInteger('amount');
            $table->foreignId('entered_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['campaign_id', 'month']);
            $table->index('month');
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->foreignId('campaign_id')->nullable()->after('form_name')->constrained()->restrictOnDelete();
            $table->index('created_at');
        });

        // What happened per day, person, source and project. Rebuilt from the records, never edited.
        Schema::create('daily_metrics', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('source_id')->nullable()->constrained('lead_sources')->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();

            foreach (['leads', 'valid_leads', 'in_time', 'late', 'contacted', 'visits_planned', 'visits_done', 'visits_missed', 'bookings', 'cancellations', 'won', 'lost', 'disqualified', 'follow_ups_due', 'follow_ups_done', 'follow_ups_missed'] as $count) {
                $table->unsignedInteger($count)->default(0);
            }

            $table->unsignedBigInteger('booking_value')->default(0);
            $table->string('row_key', 80)->virtualAs("concat_ws(':', `date`, ifnull(`user_id`, 0), ifnull(`source_id`, 0), ifnull(`project_id`, 0))")->unique();
            $table->index(['date', 'user_id']);
        });

        // Which days are in daily_metrics; a quiet day has no rows there.
        Schema::create('metric_days', function (Blueprint $table) {
            $table->date('date')->primary();
            $table->timestamp('rebuilt_at');
        });

        // One row per report email round, so a restart never sends it twice.
        Schema::create('report_runs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->date('due_on');
            $table->unsignedSmallInteger('recipients')->default(0);
            $table->timestamp('sent_at');

            $table->unique(['kind', 'due_on']);
        });
    }

    public function down(): void
    {
        foreach (['report_runs', 'metric_days', 'daily_metrics'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('campaign_id');
            $table->dropIndex(['created_at']);
        });

        Schema::dropIfExists('campaign_spend');
        Schema::dropIfExists('campaigns');
    }
};

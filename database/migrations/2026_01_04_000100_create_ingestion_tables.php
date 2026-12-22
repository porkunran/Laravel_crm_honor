<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integrations', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30)->unique();
            $table->boolean('is_enabled')->default(false);
            $table->text('credentials')->nullable(); // encrypted
            $table->json('settings')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->foreignId('connected_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('last_event_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // The questions one advert form asks, which project it is for, and which CRM field each answer fills.
        Schema::create('lead_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_id')->constrained()->restrictOnDelete();
            $table->string('external_id', 100);
            $table->string('name', 150);
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->json('questions')->nullable();
            $table->json('field_map')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['integration_id', 'external_id']);
        });

        Schema::create('inbound_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_id')->constrained()->restrictOnDelete();
            $table->string('external_id', 191);
            $table->string('source_key', 50)->nullable(); // lead_sources.system_key, once known
            $table->foreignId('lead_form_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('form_name', 150)->nullable();
            $table->string('title', 200)->nullable(); // who it is from, for lists
            $table->longText('payload')->nullable(); // encrypted; emptied after 180 days
            $table->string('status', 20)->default('received');
            $table->string('outcome', 30)->nullable();
            $table->string('problem', 500)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->foreignId('lead_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['integration_id', 'external_id']);
            $table->index(['status', 'received_at']);
            $table->index(['integration_id', 'received_at']);
        });

        // Other names portals and forms use for our projects.
        Schema::create('project_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('alias', 150);
            $table->string('alias_key', 150)->unique();
            $table->timestamps();
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->string('form_name', 150)->nullable()->after('source_id');
            $table->boolean('project_unknown')->default(false)->after('project_id'); // came in without a project we recognise
        });
    }

    public function down(): void
    {
        Schema::table('leads', fn (Blueprint $table) => $table->dropColumn(['form_name', 'project_unknown']));
        Schema::dropIfExists('project_aliases');
        Schema::dropIfExists('inbound_events');
        Schema::dropIfExists('lead_forms');
        Schema::dropIfExists('integrations');
    }
};

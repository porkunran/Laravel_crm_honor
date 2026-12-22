<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->boolean('is_draft')->default(false)->after('status'); // still being set up: not offered for leads
            $table->string('address')->nullable()->after('locality_id');
            $table->date('possession_on')->nullable()->after('is_draft');
            $table->string('rera_number', 50)->nullable()->after('possession_on');
            $table->string('commission_type', 20)->nullable()->after('rera_number');
            $table->decimal('commission_value', 12, 2)->nullable()->after('commission_type');
            $table->json('payment_plan')->nullable()->after('commission_value'); // template copied to each booking
        });

        Schema::create('towers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('name', 20);
            $table->unsignedSmallInteger('floors')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['project_id', 'name']);
        });

        Schema::create('unit_configurations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('bhk');
            $table->foreignId('property_type_id')->constrained('master_data_options')->restrictOnDelete();
            $table->foreignId('facing_id')->nullable()->constrained('master_data_options')->restrictOnDelete(); // null = any
            $table->unsignedInteger('carpet_min_sqft');
            $table->unsignedInteger('carpet_max_sqft');
            $table->unsignedInteger('saleable_min_sqft');
            $table->unsignedInteger('saleable_max_sqft');
            $table->decimal('rate_per_saleable_sqft', 10, 2); // the current rate; its history is in price_lists
            $table->unsignedBigInteger('price_min');
            $table->unsignedBigInteger('price_max');
            $table->unsignedSmallInteger('planned_units')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('price_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_configuration_id')->constrained()->restrictOnDelete();
            $table->decimal('rate_per_saleable_sqft', 10, 2);
            $table->decimal('previous_rate', 10, 2)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->index();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('tower_id')->nullable()->constrained()->restrictOnDelete(); // null = villa or plot
            $table->foreignId('unit_configuration_id')->constrained()->restrictOnDelete();
            $table->string('number', 20);
            $table->smallInteger('floor')->default(0);
            $table->unsignedInteger('carpet_sqft');
            $table->unsignedInteger('saleable_sqft');
            $table->foreignId('facing_id')->nullable()->constrained('master_data_options')->restrictOnDelete();
            $table->string('status', 20)->default('available');
            $table->foreignId('blocked_for_lead_id')->nullable()->constrained('leads')->restrictOnDelete();
            $table->foreignId('blocked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('blocked_until')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['project_id', 'number']);
            $table->index(['project_id', 'status']);
            $table->index(['status', 'blocked_until']);
        });

        Schema::create('project_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20); // photo, brochure
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('customer_project_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requirement_id')->constrained('customer_requirements')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_configuration_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('score');
            $table->json('criteria');
            $table->string('status', 20)->default('new');
            $table->timestamp('contacted_at')->nullable();
            $table->foreignId('contacted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('dismiss_reason_id')->nullable()->constrained('master_data_options')->restrictOnDelete();
            $table->foreignId('converted_lead_id')->nullable()->constrained('leads')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['requirement_id', 'unit_configuration_id'], 'matches_requirement_configuration_unique');
            $table->index(['project_id', 'status', 'score']);
        });
    }

    public function down(): void
    {
        foreach (['customer_project_matches', 'project_media', 'units', 'price_lists', 'unit_configurations', 'towers'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['is_draft', 'address', 'possession_on', 'rera_number', 'commission_type', 'commission_value', 'payment_plan']));
    }
};

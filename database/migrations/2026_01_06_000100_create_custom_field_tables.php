<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Extra details an admin adds to leads or customers. One row per answer, in the column of its type, so lists can filter on it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_field_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('entity', 20); // lead or customer
            $table->string('type', 20); // text, number, date or choice; never changes, because the answers depend on it
            $table->string('label', 60);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['entity', 'label']);
        });

        Schema::create('custom_field_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('definition_id')->constrained('custom_field_definitions')->restrictOnDelete();
            $table->string('label', 100);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('custom_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('definition_id')->constrained('custom_field_definitions')->restrictOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->restrictOnDelete(); // one of these two is set
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('value_string')->nullable();
            $table->decimal('value_number', 15, 2)->nullable();
            $table->date('value_date')->nullable();
            $table->foreignId('value_option_id')->nullable()->constrained('custom_field_options')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['definition_id', 'lead_id']);
            $table->unique(['definition_id', 'customer_id']);
            $table->index(['definition_id', 'value_string']);
            $table->index(['definition_id', 'value_number']);
            $table->index(['definition_id', 'value_date']);
            $table->index(['definition_id', 'value_option_id']);
        });
    }

    public function down(): void
    {
        foreach (['custom_field_values', 'custom_field_options', 'custom_field_definitions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

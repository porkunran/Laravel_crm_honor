<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->index();
            $table->string('primary_phone', 20)->unique(); // E.164; one customer per number, for good
            $table->string('email')->nullable()->index();
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('do_not_contact_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('customer_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('bhk')->nullable(); // 4 means four or more
            $table->unsignedBigInteger('budget_min')->nullable();
            $table->unsignedBigInteger('budget_max')->nullable();
            $table->unsignedInteger('area_min_sqft')->nullable(); // saleable
            $table->unsignedInteger('area_max_sqft')->nullable(); // saleable
            $table->decimal('rate_max', 10, 2)->nullable(); // per saleable sq ft
            $table->foreignId('purpose_id')->nullable()->constrained('master_data_options')->restrictOnDelete();
            $table->foreignId('timeline_id')->nullable()->constrained('master_data_options')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'budget_max']);
        });

        Schema::create('requirement_localities', function (Blueprint $table) {
            $table->foreignId('requirement_id')->constrained('customer_requirements')->cascadeOnDelete();
            $table->foreignId('locality_id')->constrained()->restrictOnDelete();
            $table->primary(['requirement_id', 'locality_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('requirement_localities');
        Schema::dropIfExists('customer_requirements');
        Schema::dropIfExists('customers');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('master_data_groups', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('name', 100);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('master_data_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained('master_data_groups')->restrictOnDelete();
            $table->string('system_key', 80)->nullable()->unique();
            $table->string('label', 100);
            $table->string('system_meaning', 50)->nullable();
            $table->string('phase', 30)->nullable();
            $table->string('colour', 20)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['group_id', 'label']);
            $table->index(['group_id', 'is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_data_options');
        Schema::dropIfExists('master_data_groups');
    }
};

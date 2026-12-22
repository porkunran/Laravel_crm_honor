<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->string('original_name', 190);
            $table->string('path', 190)->nullable();
            $table->string('status', 20);
            $table->json('mapping')->nullable();
            $table->string('duplicates', 20);
            $table->boolean('starts_timer')->default(false); // new enquiries: treated like leads that just came in
            $table->string('problem', 500)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->foreignId('undone_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained()->cascadeOnDelete();
            $table->string('sheet', 20);
            $table->unsignedInteger('row_number'); // as Excel shows it
            $table->json('data')->nullable();
            $table->json('problems')->nullable();
            $table->string('status', 20);
            $table->string('match_key', 190)->nullable();
            $table->boolean('is_existing')->default(false);
            $table->string('result', 300)->nullable();
            $table->unsignedBigInteger('record_id')->nullable(); // the lead, project, unit type or unit it became
            $table->boolean('created_record')->default(false);
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->boolean('created_customer')->default(false);
            $table->unsignedBigInteger('last_activity_id')->nullable(); // anything later means someone worked on it
            $table->timestamps();

            $table->unique(['import_id', 'sheet', 'row_number']);
            $table->index(['import_id', 'status', 'id']);
        });

        // The column choices last used for files with these headings.
        Schema::create('import_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('signature', 64);
            $table->json('mapping');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['kind', 'signature']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_mappings');
        Schema::dropIfExists('import_rows');
        Schema::dropIfExists('imports');
    }
};

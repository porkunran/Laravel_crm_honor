<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('channel', 20);
            $table->string('source', 150); // where they agreed: a form, a chat, or a person who asked
            $table->foreignId('recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('given_at');
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['customer_id', 'channel', 'withdrawn_at']);
        });

        Schema::create('whatsapp_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('language', 15);
            $table->string('status', 30);
            $table->text('body');
            $table->string('purpose', 30)->nullable();
            $table->json('variables')->nullable(); // what fills {{1}}, {{2}}…
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['name', 'language']);
        });

        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete(); // who sent it, or the executive alerted
            $table->foreignId('whatsapp_template_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('direction', 10);
            $table->string('external_id', 191)->nullable()->unique();
            $table->text('body')->nullable();
            $table->string('status', 20);
            $table->string('problem', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['customer_id', 'direction', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('whatsapp_templates');
        Schema::dropIfExists('consents');
    }
};

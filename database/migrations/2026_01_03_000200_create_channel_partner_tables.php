<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channel_partners', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('firm', 100)->nullable();
            $table->string('phone', 20)->unique();
            $table->string('email')->nullable();
            $table->string('rera_number', 50)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        // A broker's own rate for one project, used instead of the project's rate.
        Schema::create('channel_partner_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_partner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('commission_type', 20);
            $table->decimal('commission_value', 12, 2);
            $table->timestamps();

            $table->unique(['channel_partner_id', 'project_id']);
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->foreignId('channel_partner_id')->nullable()->after('source_id')->constrained()->restrictOnDelete();
            $table->timestamp('partner_registered_at')->nullable()->after('channel_partner_id');
        });

        // Each time a broker says "this customer is mine", with what was decided.
        Schema::create('partner_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('channel_partner_id')->constrained()->restrictOnDelete();
            $table->string('status', 20); // pending, accepted, refused
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_claims');
        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('channel_partner_id');
            $table->dropColumn('partner_registered_at');
        });
        Schema::dropIfExists('channel_partner_rates');
        Schema::dropIfExists('channel_partners');
    }
};

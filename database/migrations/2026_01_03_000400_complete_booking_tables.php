<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('unit_id')->nullable()->after('project_id')->constrained()->restrictOnDelete(); // null until the project's units are entered
            $table->date('agreement_on')->nullable();
            $table->date('registered_on')->nullable();
            $table->string('registration_office', 100)->nullable();
            $table->string('registration_number', 50)->nullable();
            $table->date('handed_over_on')->nullable();
            $table->timestamp('cancelled_at')->nullable()->index();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->unsignedBigInteger('refund_amount')->nullable();
            $table->date('refunded_on')->nullable();

            // The last guard against selling a unit twice, whatever two people save at the same moment.
            $table->unsignedBigInteger('active_unit_id')->nullable()
                ->virtualAs('if(`cancelled_at` is null and `deleted_at` is null, `unit_id`, null)')->unique();
        });

        Schema::create('booking_applicants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->string('name', 100);
            $table->string('relation', 50)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('payment_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('sort_order');
            $table->string('title', 100);
            $table->unsignedBigInteger('amount');
            $table->date('due_on')->nullable(); // null = waits for a stage of construction
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['due_on', 'reminded_at']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->date('paid_on')->index();
            $table->foreignId('mode_id')->nullable()->constrained('master_data_options')->restrictOnDelete();
            $table->string('reference', 100)->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->string('void_reason')->nullable(); // set when a wrong entry is taken back
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->restrictOnDelete();
            $table->string('bank', 100);
            $table->unsignedBigInteger('amount');
            $table->string('status', 20);
            $table->date('applied_on')->nullable();
            $table->date('sanctioned_on')->nullable();
            $table->date('disbursed_on')->nullable();
            $table->timestamp('pending_alerted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('booking_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->foreignId('type_id')->constrained('master_data_options')->restrictOnDelete();
            $table->string('path'); // on the private disk, outside the web root
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('partner_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('channel_partner_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('commission_type', 20)->nullable();
            $table->decimal('commission_value', 12, 2)->nullable();
            $table->unsignedBigInteger('amount'); // 0 = no rate was set; an admin enters it on approval
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->date('paid_on')->nullable();
            $table->string('payment_reference', 100)->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // Bookings from before this milestone get their first applicant and payment, so their page is complete.
        DB::statement('insert into booking_applicants (booking_id, is_primary, name, phone, email, created_at, updated_at)
            select bookings.id, 1, customers.name, customers.primary_phone, customers.email, now(), now() from bookings join customers on customers.id = bookings.customer_id');
        DB::statement('insert into payments (booking_id, amount, paid_on, recorded_by, created_at, updated_at)
            select id, booking_amount, booked_on, booked_by, now(), now() from bookings where booking_amount > 0');
    }

    public function down(): void
    {
        foreach (['partner_commissions', 'booking_documents', 'loans', 'payments', 'payment_milestones', 'booking_applicants'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('active_unit_id'));
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('unit_id');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['agreement_on', 'registered_on', 'registration_office', 'registration_number', 'handed_over_on', 'cancelled_at', 'cancel_reason', 'refund_amount', 'refunded_on']);
        });
    }
};

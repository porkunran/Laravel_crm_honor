<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_requirements', function (Blueprint $table) {
            // The booking that met this need. It is active again when that booking is cancelled.
            $table->foreignId('fulfilled_by_booking_id')->nullable()->after('is_active')->constrained('bookings')->restrictOnDelete();
        });

        // Bookings made before this rule.
        DB::table('customer_requirements')->join('leads', 'leads.requirement_id', '=', 'customer_requirements.id')->join('bookings', 'bookings.lead_id', '=', 'leads.id')
            ->whereNull('bookings.cancelled_at')->whereNull('bookings.deleted_at')
            ->update(['customer_requirements.is_active' => false, 'customer_requirements.fulfilled_by_booking_id' => DB::raw('bookings.id')]);
    }

    public function down(): void
    {
        DB::table('customer_requirements')->whereNotNull('fulfilled_by_booking_id')->update(['is_active' => true]);

        Schema::table('customer_requirements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fulfilled_by_booking_id');
        });
    }
};

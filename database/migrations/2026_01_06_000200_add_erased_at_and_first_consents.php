<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Personal data (India DPDP Act): when a customer was erased, and how each one came to share their details. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', fn (Blueprint $table) => $table->dateTime('erased_at')->nullable()->after('do_not_contact_at'));

        // Customers from before this release: their first enquiry is what they agreed to.
        DB::statement("insert into consents (customer_id, channel, source, recorded_by, given_at, withdrawn_at, created_at, updated_at)
            select leads.customer_id, 'enquiry', left(concat_ws(' · ', lead_sources.name, leads.form_name), 150), leads.created_by, leads.created_at, customers.do_not_contact_at, now(), now()
            from leads join lead_sources on lead_sources.id = leads.source_id join customers on customers.id = leads.customer_id
            where leads.id in (select min(id) from leads group by customer_id)");
    }

    public function down(): void
    {
        DB::table('consents')->where('channel', 'enquiry')->delete();
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('erased_at'));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Visits planned before site visits had their own table: give each one its visit record. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("insert into site_visits (lead_id, customer_id, project_id, follow_up_id, assigned_to, created_by, scheduled_at, status, created_at, updated_at)
            select follow_ups.lead_id, follow_ups.customer_id, leads.project_id, follow_ups.id, follow_ups.assigned_to, follow_ups.created_by, follow_ups.due_at, 'scheduled', follow_ups.created_at, now()
            from follow_ups join leads on leads.id = follow_ups.lead_id
            where follow_ups.type = 'visit' and follow_ups.status = 'open' and follow_ups.deleted_at is null");
    }

    public function down(): void
    {
        // The visits go with their table when the migration before this one is undone.
    }
};

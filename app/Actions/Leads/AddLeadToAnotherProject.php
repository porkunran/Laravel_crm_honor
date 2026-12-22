<?php

namespace App\Actions\Leads;

use App\Domain\Leads\NextStep;
use App\Events\RequirementChanged;
use App\Models\Customer;
use App\Models\CustomerRequirement;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The customer also likes another project: a second, linked lead with its own stage and follow-ups. */
class AddLeadToAnotherProject
{
    public function __construct(private readonly OpenLead $openLead) {}

    /**
     * @param  string|null  $title  the first line on the new lead's timeline
     * @param  CustomerRequirement|null  $need  what to copy, when it is not what the lead itself was about
     */
    public function handle(Lead $lead, Project $project, User $actor, ?string $title = null, ?NextStep $next = null, ?CustomerRequirement $need = null): Lead
    {
        return DB::transaction(function () use ($lead, $project, $actor, $title, $next, $need) {
            $need ??= $lead->requirement;
            $customer = Customer::query()->lockForUpdate()->findOrFail($lead->customer_id);

            if ($customer->do_not_contact_at) {
                throw ValidationException::withMessages(['project_id' => 'This customer asked not to be contacted']);
            }

            if ($customer->leads()->open()->where('project_id', $project->id)->exists()) {
                throw ValidationException::withMessages(['project_id' => "{$customer->name} already has an open lead for {$project->name}"]);
            }

            $requirement = $need?->replicate(['fulfilled_by_booking_id'])->fill(['is_active' => true]) ?? $customer->requirements()->make();
            $requirement->save();
            $requirement->localities()->sync($need?->localities->modelKeys() ?? []);

            $owner = $lead->owner?->is_active ? $lead->owner : null;

            $new = $this->openLead->handle($customer, $project->id, $lead->source_id, $requirement, null, $next, $actor, $lead, $owner, $title ?? "Also interested in {$project->name}");

            event(new RequirementChanged($requirement));

            // The broker brought the customer, so their credit covers this project as well.
            if ($lead->isOpen() && $lead->channel_partner_id) {
                $new->update(['channel_partner_id' => $lead->channel_partner_id, 'partner_registered_at' => $lead->partner_registered_at]);
            }

            return $new;
        });
    }
}

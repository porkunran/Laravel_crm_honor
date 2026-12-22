<?php

namespace App\Actions\Leads;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The customer also likes another project: a second, linked lead with its own stage and follow-ups. */
class AddLeadToAnotherProject
{
    public function __construct(private readonly OpenLead $openLead) {}

    public function handle(Lead $lead, Project $project, User $actor): Lead
    {
        return DB::transaction(function () use ($lead, $project, $actor) {
            $customer = Customer::query()->lockForUpdate()->findOrFail($lead->customer_id);

            if ($customer->do_not_contact_at) {
                throw ValidationException::withMessages(['project_id' => 'This customer asked not to be contacted']);
            }

            if ($customer->leads()->open()->where('project_id', $project->id)->exists()) {
                throw ValidationException::withMessages(['project_id' => "{$customer->name} already has an open lead for {$project->name}"]);
            }

            $requirement = $lead->requirement?->replicate() ?? $customer->requirements()->make();
            $requirement->save();
            $requirement->localities()->sync($lead->requirement?->localities->modelKeys() ?? []);

            $owner = $lead->owner?->is_active ? $lead->owner : null;

            return $this->openLead->handle($customer, $project->id, $lead->source_id, $requirement, null, null, $actor, $lead, $owner, "Also interested in {$project->name}");
        });
    }
}

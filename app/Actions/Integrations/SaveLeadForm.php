<?php

namespace App\Actions\Integrations;

use App\Models\LeadForm;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Which project a form is for, which field each answer fills, and whether its leads come in. */
class SaveLeadForm
{
    /** @param  array{project_id?: int|null, is_active?: bool, field_map?: array<string, string>}  $data */
    public function handle(LeadForm $form, array $data, User $actor): LeadForm
    {
        return DB::transaction(function () use ($form, $data, $actor) {
            $form->update(array_intersect_key($data, array_flip(['project_id', 'is_active', 'field_map'])));

            if ($form->wasChanged()) {
                activity('integrations')->performedOn($form)->causedBy($actor)->event('updated')->withProperties(['attributes' => ['form' => $form->name, 'project' => $form->project()->value('name') ?? 'Any / not sure', 'on' => $form->is_active]])->log("Lead form changed: {$form->name}");
            }

            return $form;
        });
    }
}

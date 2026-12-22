<?php

namespace App\Policies;

use App\Models\CustomerRequirement;
use App\Models\User;

class CustomerRequirementPolicy
{
    public function view(User $actor, CustomerRequirement $requirement): bool
    {
        return $actor->can('view', $requirement->customer);
    }

    /** Whoever works the lead it belongs to. */
    public function update(User $actor, CustomerRequirement $requirement): bool
    {
        return $requirement->customer->leads()->where('requirement_id', $requirement->id)->visibleTo($actor)->exists();
    }
}

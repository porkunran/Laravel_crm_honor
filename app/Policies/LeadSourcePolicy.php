<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\LeadSource;
use App\Models\User;

class LeadSourcePolicy
{
    public function viewAny(User $actor): bool
    {
        return true;
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::ManageMasterData->value);
    }

    public function update(User $actor, LeadSource $leadSource): bool
    {
        return $actor->can(PermissionName::ManageMasterData->value);
    }
}

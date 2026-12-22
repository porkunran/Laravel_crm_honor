<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Locality;
use App\Models\User;

class LocalityPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::ManageMasterData->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::ManageMasterData->value);
    }

    public function update(User $actor, Locality $locality): bool
    {
        return $actor->can(PermissionName::ManageMasterData->value);
    }
}

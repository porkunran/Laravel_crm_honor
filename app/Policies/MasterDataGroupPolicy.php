<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\MasterDataGroup;
use App\Models\User;

class MasterDataGroupPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::ManageMasterData->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::ManageMasterData->value);
    }

    public function update(User $actor, MasterDataGroup $masterDataGroup): bool
    {
        return $actor->can(PermissionName::ManageMasterData->value);
    }
}

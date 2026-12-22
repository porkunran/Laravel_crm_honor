<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\MasterDataOption;
use App\Models\User;

class MasterDataOptionPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::ManageMasterData->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::ManageMasterData->value);
    }

    public function update(User $actor, MasterDataOption $masterDataOption): bool
    {
        return $actor->can(PermissionName::ManageMasterData->value);
    }
}

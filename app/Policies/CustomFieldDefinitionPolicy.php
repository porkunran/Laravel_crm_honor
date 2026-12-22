<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\CustomFieldDefinition;
use App\Models\User;

class CustomFieldDefinitionPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::ManageMasterData->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::ManageMasterData->value);
    }

    public function update(User $actor, CustomFieldDefinition $definition): bool
    {
        return $actor->can(PermissionName::ManageMasterData->value);
    }

    /** Hidden, never deleted: old answers keep their question. */
    public function delete(User $actor, CustomFieldDefinition $definition): bool
    {
        return false;
    }
}

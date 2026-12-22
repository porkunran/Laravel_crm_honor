<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Team;
use App\Models\User;

class TeamPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::ManageUsers->value);
    }

    public function view(User $actor, Team $team): bool
    {
        return $actor->can(PermissionName::ManageUsers->value) || $team->manager_id === $actor->id || $actor->team_id === $team->id;
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::ManageUsers->value);
    }

    public function update(User $actor, Team $team): bool
    {
        return $actor->can(PermissionName::ManageUsers->value);
    }
}

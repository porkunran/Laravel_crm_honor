<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::ViewTeam->value) || $actor->can(PermissionName::ManageUsers->value);
    }

    public function view(User $actor, User $user): bool
    {
        return User::query()->visibleTo($actor)->whereKey($user->getKey())->exists();
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::ManageUsers->value);
    }

    public function update(User $actor, User $user): bool
    {
        return $actor->can(PermissionName::ManageUsers->value);
    }
}

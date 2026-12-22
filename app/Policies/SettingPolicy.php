<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Setting;
use App\Models\User;

class SettingPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::ManageSettings->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::ManageSettings->value);
    }

    public function update(User $actor, Setting $setting): bool
    {
        return $actor->can(PermissionName::ManageSettings->value);
    }
}

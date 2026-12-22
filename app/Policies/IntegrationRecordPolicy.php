<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Connections, their events and templates hold keys and personal data, so only admins see or change them. */
abstract class IntegrationRecordPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::ManageIntegrations->value);
    }

    public function view(User $actor, Model $record): bool
    {
        return $actor->can(PermissionName::ManageIntegrations->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::ManageIntegrations->value);
    }

    public function update(User $actor, Model $record): bool
    {
        return $actor->can(PermissionName::ManageIntegrations->value);
    }

    public function delete(User $actor, Model $record): bool
    {
        return $actor->can(PermissionName::ManageIntegrations->value);
    }
}

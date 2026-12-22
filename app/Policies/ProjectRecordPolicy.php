<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Towers, unit types, prices and media: everyone reads them, project admins change them. */
abstract class ProjectRecordPolicy
{
    public function viewAny(User $actor): bool
    {
        return true;
    }

    public function view(User $actor, Model $record): bool
    {
        return true;
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::ManageProjects->value);
    }

    public function update(User $actor, Model $record): bool
    {
        return $actor->can(PermissionName::ManageProjects->value);
    }

    public function delete(User $actor, Model $record): bool
    {
        return $actor->can(PermissionName::ManageProjects->value);
    }
}

<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public function viewAny(User $actor): bool
    {
        return true;
    }

    public function view(User $actor, Project $project): bool
    {
        return true;
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::ManageProjects->value);
    }

    public function update(User $actor, Project $project): bool
    {
        return $actor->can(PermissionName::ManageProjects->value);
    }
}

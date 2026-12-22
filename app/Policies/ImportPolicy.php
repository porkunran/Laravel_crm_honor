<?php

namespace App\Policies;

use App\Enums\ImportKind;
use App\Enums\PermissionName;
use App\Models\Import;
use App\Models\User;

/** Managers and admins import leads, admins also projects. Everyone sees their own imports; admins see all and can undo. */
class ImportPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::ImportLeads->value);
    }

    public function create(User $actor, ImportKind $kind = ImportKind::Leads): bool
    {
        return $actor->can(($kind === ImportKind::Leads ? PermissionName::ImportLeads : PermissionName::ManageProjects)->value);
    }

    public function view(User $actor, Import $import): bool
    {
        return $this->viewAny($actor) && ($import->user_id === $actor->id || $actor->can(PermissionName::ManageUsers->value));
    }

    public function update(User $actor, Import $import): bool
    {
        return $this->view($actor, $import) && $this->create($actor, $import->kind);
    }

    public function undo(User $actor, Import $import): bool
    {
        return $actor->can(PermissionName::ManageUsers->value);
    }
}

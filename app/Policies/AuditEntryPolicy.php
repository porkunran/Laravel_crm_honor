<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\AuditEntry;
use App\Models\User;

/** The audit log can be read, never changed. */
class AuditEntryPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::ViewAudit->value);
    }

    public function update(User $actor, AuditEntry $entry): bool
    {
        return false;
    }

    public function delete(User $actor, AuditEntry $entry): bool
    {
        return false;
    }
}

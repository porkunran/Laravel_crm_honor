<?php

namespace App\Policies;

use App\Models\LeadStatusChange;
use App\Models\User;

/** History: written by the CRM, never changed. */
class LeadStatusChangePolicy
{
    public function view(User $actor, LeadStatusChange $change): bool
    {
        return $actor->can('view', $change->lead);
    }

    public function update(User $actor, LeadStatusChange $change): bool
    {
        return false;
    }

    public function delete(User $actor, LeadStatusChange $change): bool
    {
        return false;
    }
}

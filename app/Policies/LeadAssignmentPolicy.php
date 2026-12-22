<?php

namespace App\Policies;

use App\Models\LeadAssignment;
use App\Models\User;

/** History: written by the CRM, never changed. */
class LeadAssignmentPolicy
{
    public function view(User $actor, LeadAssignment $assignment): bool
    {
        return $actor->can('view', $assignment->lead);
    }

    public function update(User $actor, LeadAssignment $assignment): bool
    {
        return false;
    }

    public function delete(User $actor, LeadAssignment $assignment): bool
    {
        return false;
    }
}

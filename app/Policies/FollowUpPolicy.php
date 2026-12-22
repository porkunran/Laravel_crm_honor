<?php

namespace App\Policies;

use App\Models\FollowUp;
use App\Models\User;

class FollowUpPolicy
{
    public function viewAny(User $actor): bool
    {
        return true;
    }

    public function view(User $actor, FollowUp $followUp): bool
    {
        return $actor->can('view', $followUp->lead);
    }

    public function update(User $actor, FollowUp $followUp): bool
    {
        return $followUp->assigned_to === $actor->id || $actor->can('update', $followUp->lead);
    }

    public function delete(User $actor, FollowUp $followUp): bool
    {
        return false;
    }
}

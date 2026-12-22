<?php

namespace App\Policies;

use App\Models\ProjectMatch;
use App\Models\User;

/** A match belongs to the customer: whoever may read or work with them may read or work on it. */
class ProjectMatchPolicy
{
    public function viewAny(User $actor): bool
    {
        return true;
    }

    public function view(User $actor, ProjectMatch $match): bool
    {
        return $actor->can('view', $match->customer);
    }

    public function update(User $actor, ProjectMatch $match): bool
    {
        return $actor->can('update', $match->customer);
    }
}

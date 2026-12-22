<?php

namespace App\Policies;

use App\Models\Activity;
use App\Models\User;

/** The timeline can be read and added to, never changed. */
class ActivityPolicy
{
    public function view(User $actor, Activity $activity): bool
    {
        return $actor->can('view', $activity->customer);
    }

    public function update(User $actor, Activity $activity): bool
    {
        return false;
    }

    public function delete(User $actor, Activity $activity): bool
    {
        return false;
    }
}

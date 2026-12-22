<?php

namespace App\Policies;

use App\Models\SavedFilter;
use App\Models\User;

class SavedFilterPolicy
{
    public function update(User $actor, SavedFilter $filter): bool
    {
        return $filter->user_id === $actor->id;
    }

    public function delete(User $actor, SavedFilter $filter): bool
    {
        return $filter->user_id === $actor->id;
    }
}

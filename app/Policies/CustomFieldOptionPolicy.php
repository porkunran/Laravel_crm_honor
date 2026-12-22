<?php

namespace App\Policies;

use App\Models\CustomFieldOption;
use App\Models\User;

/** The choices of a field follow the field. */
class CustomFieldOptionPolicy
{
    public function update(User $actor, CustomFieldOption $option): bool
    {
        return $actor->can('update', $option->definition);
    }

    public function delete(User $actor, CustomFieldOption $option): bool
    {
        return false;
    }
}

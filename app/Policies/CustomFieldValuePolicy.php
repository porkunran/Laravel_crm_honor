<?php

namespace App\Policies;

use App\Models\CustomFieldValue;
use App\Models\User;

/** An answer follows the lead or customer it is about. */
class CustomFieldValuePolicy
{
    public function view(User $actor, CustomFieldValue $value): bool
    {
        return $actor->can('view', $value->lead ?? $value->customer);
    }

    public function update(User $actor, CustomFieldValue $value): bool
    {
        return $actor->can('update', $value->lead ?? $value->customer);
    }
}

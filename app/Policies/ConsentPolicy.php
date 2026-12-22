<?php

namespace App\Policies;

use App\Models\Consent;
use App\Models\User;

/** Read with the customer; kept as a record, so never changed by hand. */
class ConsentPolicy
{
    public function view(User $actor, Consent $record): bool
    {
        return $record->customer !== null && $actor->can('view', $record->customer);
    }

    public function update(User $actor, Consent $record): bool
    {
        return false;
    }

    public function delete(User $actor, Consent $record): bool
    {
        return false;
    }
}

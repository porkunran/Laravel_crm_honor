<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WhatsAppMessage;

/** Read with the customer; kept as a record, so never changed by hand. */
class WhatsAppMessagePolicy
{
    public function view(User $actor, WhatsAppMessage $record): bool
    {
        return $record->customer !== null && $actor->can('view', $record->customer);
    }

    public function update(User $actor, WhatsAppMessage $record): bool
    {
        return false;
    }

    public function delete(User $actor, WhatsAppMessage $record): bool
    {
        return false;
    }
}

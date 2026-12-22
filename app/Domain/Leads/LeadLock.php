<?php

namespace App\Domain\Leads;

use App\Models\Lead;
use Illuminate\Validation\ValidationException;

final class LeadLock
{
    /** Re-reads the lead for this transaction, so two people can't act on it at once, and refuses a closed one. */
    public static function open(Lead $lead): Lead
    {
        $lead = Lead::query()->lockForUpdate()->findOrFail($lead->id);

        if (! $lead->isOpen()) {
            throw ValidationException::withMessages(['lead' => 'This lead is already closed. Add a new enquiry for this customer instead.']);
        }

        return $lead;
    }
}

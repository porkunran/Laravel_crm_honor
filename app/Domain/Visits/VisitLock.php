<?php

namespace App\Domain\Visits;

use App\Domain\Leads\LeadLock;
use App\Models\SiteVisit;
use Illuminate\Validation\ValidationException;

final class VisitLock
{
    /** Holds the visit and its lead, and refuses a visit somebody has already closed. */
    public static function open(SiteVisit $visit): SiteVisit
    {
        $lead = LeadLock::open($visit->lead);
        $visit = SiteVisit::query()->lockForUpdate()->findOrFail($visit->id);

        if (! $visit->isOpen()) {
            throw ValidationException::withMessages(['visit' => "This visit is already marked {$visit->status->label()}. Refresh the page."]);
        }

        return $visit->setRelation('lead', $lead);
    }
}

<?php

namespace App\Events;

use App\Models\SiteVisit;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** The customer should hear about their visit: it was planned, moved or cancelled. */
class VisitChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param  'planned'|'moved'|'cancelled'  $what */
    public function __construct(public readonly SiteVisit $visit, public readonly string $what) {}
}

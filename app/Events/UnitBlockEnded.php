<?php

namespace App\Events;

use App\Models\Lead;
use App\Models\Unit;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** 48 hours passed without a booking, so the unit is free again. */
class UnitBlockEnded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly Unit $unit, public readonly ?Lead $lead) {}
}

<?php

namespace App\Events;

use App\Models\UnitConfiguration;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A unit type was added, or its size or rate changed. Matching listens to this from Milestone 5. */
class UnitConfigurationChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly UnitConfiguration $configuration) {}
}

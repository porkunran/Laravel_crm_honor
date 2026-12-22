<?php

namespace App\Events;

use App\Models\UnitConfiguration;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A unit type was added or removed, or its size or rate changed. Matching runs again for it. */
class UnitConfigurationChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly UnitConfiguration $configuration) {}
}

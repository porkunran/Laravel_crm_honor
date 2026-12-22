<?php

namespace App\Events;

use App\Models\CustomerRequirement;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** What a customer looks for was added or changed. */
class RequirementChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly CustomerRequirement $requirement) {}
}

<?php

namespace App\Events;

use App\Models\Project;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A project went on or off sale, or its place or possession date changed. */
class ProjectChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly Project $project) {}
}

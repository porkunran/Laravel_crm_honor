<?php

namespace App\Jobs;

use App\Actions\Matches\RunMatching;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Matches one customer's needs against every unit type on sale. Several changes in a row are one run. */
class MatchRequirement implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    /** @param  bool  $quiet  the owner gets no alert: the need is an old one from an import */
    public function __construct(public readonly int $requirementId, public readonly bool $quiet = false) {}

    public function uniqueId(): string
    {
        return $this->requirementId.($this->quiet ? ':quiet' : '');
    }

    public function handle(RunMatching $matching): void
    {
        $matching->forRequirement($this->requirementId, $this->quiet);
    }
}

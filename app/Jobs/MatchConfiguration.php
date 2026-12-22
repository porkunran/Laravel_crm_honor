<?php

namespace App\Jobs;

use App\Actions\Matches\RunMatching;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Matches one unit type against every customer. Several changes in a row are one run. */
class MatchConfiguration implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public function __construct(public readonly int $configurationId) {}

    public function uniqueId(): string
    {
        return (string) $this->configurationId;
    }

    public function handle(RunMatching $matching): void
    {
        $matching->forConfiguration($this->configurationId);
    }
}

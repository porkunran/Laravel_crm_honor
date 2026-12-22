<?php

namespace App\Domain\Matching;

/** A score out of 100 and how each criterion did. */
final readonly class MatchResult
{
    /** @param  array<string, string>  $criteria  criterion => yes, partly, no or unknown */
    public function __construct(public int $score, public array $criteria) {}
}

<?php

namespace App\Domain\Leads;

use App\Enums\FollowUpType;
use Carbon\CarbonImmutable;

/** The next action a person chose for a lead. */
final readonly class NextStep
{
    public string $title;

    public function __construct(public FollowUpType $type, public CarbonImmutable $dueAt, ?string $title = null)
    {
        $this->title = trim((string) $title) ?: $type->defaultTitle();
    }
}

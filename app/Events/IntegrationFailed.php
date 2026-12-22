<?php

namespace App\Events;

use App\Models\Integration;

/** A connection that worked has stopped working. */
final readonly class IntegrationFailed
{
    public function __construct(public Integration $integration, public string $problem) {}
}

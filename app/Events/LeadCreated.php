<?php

namespace App\Events;

use App\Models\Lead;
use App\Models\User;

/** A new lead was opened. */
final readonly class LeadCreated
{
    public function __construct(public Lead $lead, public ?User $actor) {}
}

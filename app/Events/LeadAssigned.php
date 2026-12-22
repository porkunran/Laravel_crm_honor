<?php

namespace App\Events;

use App\Models\Lead;
use App\Models\User;

/** A lead got an owner, changed owner, or found nobody to take it. */
final readonly class LeadAssigned
{
    public function __construct(public Lead $lead, public ?User $from, public ?User $to, public ?User $actor, public bool $inBulk = false) {}
}

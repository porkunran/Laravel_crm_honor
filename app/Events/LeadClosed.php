<?php

namespace App\Events;

use App\Enums\SystemStage;
use App\Models\Lead;
use App\Models\User;

/** A lead ended as Won, Lost or Disqualified. */
final readonly class LeadClosed
{
    public function __construct(public Lead $lead, public SystemStage $outcome, public ?User $actor) {}
}

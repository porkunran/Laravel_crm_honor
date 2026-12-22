<?php

namespace App\Events;

use App\Models\Lead;
use App\Models\User;

/** Every automatic retry was missed. */
final readonly class ManagerReviewNeeded
{
    public function __construct(public Lead $lead, public ?User $manager) {}
}

<?php

namespace App\Events;

use App\Models\FollowUp;
use App\Models\User;

/** A follow-up was moved; holds the new one. */
final readonly class FollowUpMoved
{
    public function __construct(public FollowUp $followUp, public ?User $actor) {}
}

<?php

namespace App\Events;

use App\Models\User;

/** Many leads or customers got a new owner in one step. */
final readonly class LeadsReassigned
{
    public function __construct(public User $to, public User $actor, public ?User $from, public int $leads, public int $customers) {}
}

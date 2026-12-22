<?php

namespace App\Events;

use App\Models\Lead;
use App\Models\User;

/** A customer enquired again about a project they already have an open lead for. */
final readonly class EnquiryRepeated
{
    public function __construct(public Lead $lead, public ?User $actor) {}
}

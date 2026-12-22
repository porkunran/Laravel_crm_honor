<?php

namespace App\Domain\Leads;

use App\Enums\AssignmentRule;
use App\Models\User;

final readonly class Assignment
{
    public function __construct(public ?User $user, public AssignmentRule $rule) {}
}

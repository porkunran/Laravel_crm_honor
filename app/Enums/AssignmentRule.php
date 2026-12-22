<?php

namespace App\Enums;

enum AssignmentRule: string
{
    case CustomerOwner = 'customer_owner';
    case ProjectTeam = 'project_team';
    case RoundRobin = 'round_robin';
    case ByHand = 'by_hand';
    case Nobody = 'nobody';

    public function label(): string
    {
        return match ($this) {
            self::CustomerOwner => 'already looks after this customer',
            self::ProjectTeam => 'project team',
            self::RoundRobin => 'round-robin',
            self::ByHand => 'chosen by a manager',
            self::Nobody => 'nobody is available',
        };
    }
}

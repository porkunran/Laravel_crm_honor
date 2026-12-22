<?php

namespace App\Enums;

/** What follows a visit. Each one sets the lead's next action, or closes the lead. */
enum VisitNextStep: string
{
    case Negotiation = 'negotiation';
    case SecondVisit = 'second_visit';
    case FollowUp = 'follow_up';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::Negotiation => 'Negotiation',
            self::SecondVisit => 'Second visit',
            self::FollowUp => 'Follow up later',
            self::Lost => 'Lost',
        };
    }

    /** @return array<string, string> */
    public static function choices(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $step) => [$step->value => $step->label()])->all();
    }
}

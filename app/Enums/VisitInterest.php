<?php

namespace App\Enums;

enum VisitInterest: string
{
    case Hot = 'hot';
    case Warm = 'warm';
    case Cold = 'cold';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function colour(): BadgeColour
    {
        return match ($this) {
            self::Hot => BadgeColour::Danger,
            self::Warm => BadgeColour::Warning,
            self::Cold => BadgeColour::Info,
        };
    }

    /** @return array<string, string> */
    public static function choices(): array
    {
        return ['hot' => 'Hot', 'warm' => 'Warm', 'cold' => 'Cold'];
    }
}

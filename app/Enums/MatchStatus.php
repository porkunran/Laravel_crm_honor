<?php

namespace App\Enums;

enum MatchStatus: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case Converted = 'converted';
    case Dismissed = 'dismissed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function colour(): BadgeColour
    {
        return match ($this) {
            self::New => BadgeColour::Brand,
            self::Contacted => BadgeColour::Info,
            self::Converted => BadgeColour::Success,
            self::Dismissed => BadgeColour::Neutral,
        };
    }
}

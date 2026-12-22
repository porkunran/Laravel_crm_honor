<?php

namespace App\Enums;

enum VisitStatus: string
{
    case Scheduled = 'scheduled';
    case Done = 'done';
    case NoShow = 'no_show';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return $this === self::NoShow ? 'No-show' : ucfirst($this->value);
    }

    public function colour(): BadgeColour
    {
        return match ($this) {
            self::Scheduled => BadgeColour::Brand,
            self::Done => BadgeColour::Success,
            self::NoShow => BadgeColour::Danger,
            self::Cancelled => BadgeColour::Neutral,
        };
    }
}

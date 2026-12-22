<?php

namespace App\Enums;

/** Where a unit stands. It only changes through blocking, bookings and registration, never by hand. */
enum UnitStatus: string
{
    case Available = 'available';
    case Blocked = 'blocked';
    case Booked = 'booked';
    case Sold = 'sold';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function colour(): BadgeColour
    {
        return match ($this) {
            self::Available => BadgeColour::Success,
            self::Blocked => BadgeColour::Warning,
            self::Booked => BadgeColour::Brand,
            self::Sold => BadgeColour::Neutral,
        };
    }

    public function canBecome(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Available => [self::Blocked, self::Booked],
            self::Blocked => [self::Available, self::Booked],
            self::Booked => [self::Available, self::Sold],
            self::Sold => [],
        }, true);
    }
}

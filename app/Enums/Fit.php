<?php

namespace App\Enums;

/** How well one criterion fits. "Not known" earns nothing, because the customer has not told us. */
enum Fit: string
{
    case Yes = 'yes';
    case Partly = 'partly';
    case No = 'no';
    case Unknown = 'unknown';

    public function mark(): string
    {
        return match ($this) {
            self::Yes => '✓',
            self::Partly => '~',
            self::No => '✗',
            self::Unknown => '?',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Yes => 'fits',
            self::Partly => 'partly fits',
            self::No => 'does not fit',
            self::Unknown => 'not given',
        };
    }

    public function colour(): BadgeColour
    {
        return match ($this) {
            self::Yes => BadgeColour::Success,
            self::Partly => BadgeColour::Warning,
            self::No => BadgeColour::Danger,
            self::Unknown => BadgeColour::Neutral,
        };
    }
}

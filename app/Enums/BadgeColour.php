<?php

namespace App\Enums;

/** Colours an admin can pick for an option. Each one maps to a contrast-checked badge style. */
enum BadgeColour: string
{
    case Neutral = 'neutral';
    case Info = 'info';
    case Brand = 'brand';
    case Violet = 'violet';
    case Success = 'success';
    case Warning = 'warning';
    case Danger = 'danger';

    public function label(): string
    {
        return match ($this) {
            self::Neutral => 'Grey',
            self::Info => 'Blue',
            self::Brand => 'Indigo',
            self::Violet => 'Violet',
            self::Success => 'Green',
            self::Warning => 'Amber',
            self::Danger => 'Red',
        };
    }
}

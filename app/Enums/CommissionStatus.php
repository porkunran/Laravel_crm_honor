<?php

namespace App\Enums;

enum CommissionStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Paid = 'paid';
    case Reversed = 'reversed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function colour(): BadgeColour
    {
        return match ($this) {
            self::Pending => BadgeColour::Warning,
            self::Approved => BadgeColour::Info,
            self::Paid => BadgeColour::Success,
            self::Reversed => BadgeColour::Neutral,
        };
    }
}

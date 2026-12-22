<?php

namespace App\Enums;

enum LoanStatus: string
{
    case Applied = 'applied';
    case Sanctioned = 'sanctioned';
    case Disbursed = 'disbursed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function colour(): BadgeColour
    {
        return $this === self::Applied ? BadgeColour::Warning : BadgeColour::Success;
    }

    /** @return array<string, string> */
    public static function choices(): array
    {
        return ['applied' => 'Applied', 'sanctioned' => 'Sanctioned', 'disbursed' => 'Disbursed'];
    }
}

<?php

namespace App\Enums;

use App\Domain\Support\Money;

enum CommissionType: string
{
    case Percent = 'percent';
    case Fixed = 'fixed';

    public function amountFor(int $agreementValue, float $value): int
    {
        return (int) round($this === self::Percent ? $agreementValue * $value / 100 : $value);
    }

    /** "2%" or "₹50,000" */
    public function describe(float $value): string
    {
        return $this === self::Percent ? rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.').'%' : Money::full((int) $value);
    }

    /** @return array<string, string> */
    public static function choices(): array
    {
        return ['percent' => '% of agreement value', 'fixed' => 'Fixed amount'];
    }
}

<?php

namespace App\Domain\Intake;

use App\Domain\Support\Money;

/** Reads bedrooms and budgets out of what customers write or pick in a form. */
final class RequirementText
{
    /** Budgets outside these are typing mistakes; the same limits as the lead form. */
    private const LOWEST = 500_000;

    private const HIGHEST = 500_000_000;

    /** "2 BHK", "3bhk flat", "2 bedroom", "2_bhk". Four or more is stored as 4. */
    public static function bhk(?string $text): ?int
    {
        return preg_match('/(?<!\d)([1-9])\s*\+?[\s_-]*(?:bhk|bed)/i', (string) $text, $parts) === 1 ? min(4, (int) $parts[1]) : null;
    }

    /**
     * "45-50 L", "₹45 L – ₹1.2 Cr", "Below 50 lakh", "Above 1 Cr", "50_lakhs_-_70_lakhs", "48 lakhs".
     * One amount on its own is the most they want to spend.
     *
     * @return array{min: int|null, max: int|null}
     */
    public static function budget(?string $text): array
    {
        $text = str_replace(['_', ',', '₹'], [' ', '', ' '], mb_strtolower((string) $text));
        $text = (string) preg_replace('/\b(rs|inr)\b\.?/', ' ', $text);
        $unit = '(lakhs|lakh|lacs|lac|l|crores|crore|cr)?\b';

        if (preg_match('/(\d+(?:\.\d+)?)\s*'.$unit.'\s*(?:-|–|—|to|and)\s*(\d+(?:\.\d+)?)\s*'.$unit.'/u', $text, $parts) === 1) {
            $to = $parts[4] ?? '';

            return self::range(self::amount($parts[1], $parts[2] !== '' ? $parts[2] : $to), self::amount($parts[3], $to !== '' ? $to : $parts[2]));
        }

        if (preg_match('/(\d+(?:\.\d+)?)\s*'.$unit.'\s*(\+)?/u', $text, $parts) !== 1) {
            return ['min' => null, 'max' => null];
        }

        $amount = self::amount($parts[1], $parts[2] ?? '');
        $isLeast = ($parts[3] ?? '') === '+' || preg_match('/above|over|more than|minimum|\bmin\b|from|starting/', $text) === 1;

        return $isLeast ? self::range($amount, null) : self::range(null, $amount);
    }

    private static function amount(string $number, string $unit): ?int
    {
        $amount = Money::parse($number.$unit);

        return $amount !== null && $amount >= self::LOWEST && $amount <= self::HIGHEST ? $amount : null;
    }

    /** @return array{min: int|null, max: int|null} */
    private static function range(?int $min, ?int $max): array
    {
        return $min !== null && $max !== null && $min > $max ? ['min' => $max, 'max' => $min] : ['min' => $min, 'max' => $max];
    }
}

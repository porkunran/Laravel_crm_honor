<?php

namespace App\Domain\Support;

/** Rupee formatting. Amounts are whole rupees. */
final class Money
{
    private const LAKH = 100_000;

    private const CRORE = 10_000_000;

    /** ₹45.6 L, ₹1.2 Cr; amounts below one lakh are written in full. */
    public static function short(int $rupees): string
    {
        $size = abs($rupees);

        // 99.95 L and above would round to "100 L", so it is shown in crore.
        return match (true) {
            $size >= 9_995_000 => self::unit($rupees, self::CRORE, $size >= 100 * self::CRORE ? 0 : 2, 'Cr'),
            $size >= self::LAKH => self::unit($rupees, self::LAKH, 1, 'L'),
            default => self::full($rupees),
        };
    }

    /** ₹45,00,000 with Indian digit grouping. */
    public static function full(int $rupees): string
    {
        $digits = (string) abs($rupees);
        $lastThree = substr($digits, -3);
        $rest = substr($digits, 0, -3);

        if ($rest !== '') {
            $rest = preg_replace('/\B(?=(\d{2})+$)/', ',', $rest).',';
        }

        return ($rupees < 0 ? '-' : '').'₹'.$rest.$lastThree;
    }

    /**
     * Reads what people type: 4500000, 45,00,000, 45 L, 45 lakh, 1.2 Cr. A small plain
     * number is lakhs, because that is how budgets are spoken ("40" = ₹40,00,000).
     */
    public static function parse(?string $text): ?int
    {
        $text = strtolower(str_replace([',', '₹', ' '], '', (string) $text));

        if (preg_match('/^(\d+(?:\.\d+)?)(l|lac|lacs|lakh|lakhs|cr|crore|crores)?$/', $text, $parts) !== 1) {
            return null;
        }

        $unit = match (true) {
            str_starts_with($parts[2] ?? '', 'l') => self::LAKH,
            str_starts_with($parts[2] ?? '', 'c') => self::CRORE,
            (float) $parts[1] < 1000 => self::LAKH,
            default => 1,
        };

        return (int) round((float) $parts[1] * $unit);
    }

    private static function unit(int $rupees, int $unit, int $decimals, string $suffix): string
    {
        $number = number_format(abs($rupees) / $unit, $decimals, '.', '');

        if (str_contains($number, '.')) {
            $number = rtrim(rtrim($number, '0'), '.');
        }

        return ($rupees < 0 ? '-' : '').'₹'.$number.' '.$suffix;
    }
}

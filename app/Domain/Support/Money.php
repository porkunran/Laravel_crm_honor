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

    private static function unit(int $rupees, int $unit, int $decimals, string $suffix): string
    {
        $number = number_format(abs($rupees) / $unit, $decimals, '.', '');

        if (str_contains($number, '.')) {
            $number = rtrim(rtrim($number, '0'), '.');
        }

        return ($rupees < 0 ? '-' : '').'₹'.$number.' '.$suffix;
    }
}

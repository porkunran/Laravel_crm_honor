<?php

namespace App\Rules;

use App\Domain\Support\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** What was spent. Unlike a budget, a plain number is rupees: "500" is ₹500, not 500 lakh. */
class SpendAmount implements ValidationRule
{
    private const MOST = 1_000_000_000;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $amount = self::parse((string) $value);

        if ($amount === null || $amount > self::MOST) {
            $fail('Enter an amount such as 25,000 or 1.5 L');
        }
    }

    public static function parse(string $text): ?int
    {
        $plain = str_replace([',', '₹', ' '], '', $text);

        return ctype_digit($plain) && strlen($plain) < 15 ? (int) $plain : (preg_match('/[a-z]/i', $plain) === 1 ? Money::parse($text) : null);
    }
}

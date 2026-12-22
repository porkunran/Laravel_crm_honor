<?php

namespace App\Rules;

use App\Domain\Support\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** An amount as people type it ("45", "45 L", "1.2 Cr"), between two limits in rupees. */
class BudgetAmount implements ValidationRule
{
    public function __construct(private readonly int $from = 500_000, private readonly int $to = 500_000_000) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $amount = Money::parse(is_scalar($value) ? (string) $value : null);

        if ($amount === null || $amount < $this->from || $amount > $this->to) {
            $fail('Enter an amount from '.Money::short($this->from).' to '.Money::short($this->to).', like 45 L or 1.2 Cr');
        }
    }
}

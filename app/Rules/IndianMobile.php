<?php

namespace App\Rules;

use App\Domain\Support\PhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class IndianMobile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! PhoneNumber::isIndianMobile($value)) {
            $fail('Enter a 10-digit mobile number');
        }
    }
}

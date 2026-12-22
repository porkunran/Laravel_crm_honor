<?php

namespace App\Rules;

use App\Domain\Support\PhoneNumber;
use App\Models\Customer;
use Closure;

final class CustomerRules
{
    /** @return array<string, list<mixed>> */
    public static function rules(?Customer $customer = null): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'mobile' => ['bail', 'required', 'string', function (string $attribute, mixed $value, Closure $fail) use ($customer) {
                $phone = PhoneNumber::toE164($value);

                // A foreign number that came in by itself may stay; new ones must be Indian mobiles.
                if ($customer && $phone === $customer->primary_phone) {
                    return;
                }

                if (! PhoneNumber::isIndianMobile($value)) {
                    $fail('Enter a 10-digit mobile number');
                } elseif ($customer && Customer::withTrashed()->where('primary_phone', $phone)->exists()) {
                    $fail('Another customer already has this mobile number');
                }
            }],
            'email' => ['nullable', 'string', 'email:rfc,filter', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'name.*' => "Enter the customer's name",
            'mobile.required' => 'Enter a 10-digit mobile number',
            'email.*' => 'Enter an email like name@example.com',
        ];
    }
}

<?php

namespace App\Rules;

use App\Domain\Support\PhoneNumber;
use App\Models\ChannelPartner;
use Closure;

/** A broker's entry in the register. */
final class PartnerRules
{
    /** @return array<string, list<mixed>> */
    public static function rules(?ChannelPartner $partner = null): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'firm' => ['nullable', 'string', 'max:100'],
            'mobile' => ['bail', 'required', 'string', new IndianMobile, function (string $attribute, mixed $value, Closure $fail) use ($partner) {
                if ($known = ChannelPartner::withTrashed()->where('phone', PhoneNumber::toE164($value))->when($partner, fn ($query) => $query->whereKeyNot($partner?->id))->first()) {
                    $fail("{$known->name} already has this mobile number");
                }
            }],
            'email' => ['nullable', 'string', 'email:rfc,filter', 'max:255'],
            'rera_number' => ['nullable', 'string', 'max:50'],
            'is_active' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'name.*' => 'Enter a name of 2 to 100 characters',
            'firm.*' => 'Shorten the firm name to 100 characters',
            'mobile.required' => 'Enter a 10-digit mobile number',
            'email.*' => 'Enter an email like name@example.com',
            'rera_number.*' => 'Shorten the RERA number to 50 characters',
        ];
    }
}

<?php

namespace App\Rules;

use App\Domain\Intake\RequirementText;
use App\Domain\Support\PhoneNumber;
use Closure;
use Illuminate\Validation\Rule;

/** The ready-made form on our website. A visitor needs to give only a name and a mobile. */
final class EnquiryFormRules
{
    /**
     * @param  list<string>  $projects  the names on offer
     * @return array<string, list<mixed>>
     */
    public static function rules(array $projects): array
    {
        return [
            'mobile' => ['bail', 'required', 'string', 'max:30', function (string $attribute, mixed $value, Closure $fail) {
                // People abroad buy homes here too; the lead form for our own staff stays Indian only.
                if (PhoneNumber::toE164((string) $value) === null) {
                    $fail('Enter a 10-digit mobile number. Start with + for a number outside India.');
                }
            }],
            'project' => ['nullable', Rule::in($projects)],
            'budget' => ['nullable', 'string', 'max:60', function (string $attribute, mixed $value, Closure $fail) {
                if (array_filter(RequirementText::budget((string) $value)) === []) {
                    $fail('Enter an amount like 45 L, or 45 L to 60 L');
                }
            }],
            'message' => ['nullable', 'string', 'max:2000'],
        ] + array_intersect_key(CustomerRules::rules(), ['name' => true, 'email' => true]);
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return ['name.*' => 'Enter your name', 'mobile.required' => 'Enter a 10-digit mobile number', 'mobile.max' => 'Enter a 10-digit mobile number', 'project.*' => 'Choose a project from the list', 'budget.max' => 'Enter an amount like 45 L, or 45 L to 60 L', 'message.*' => 'Shorten your message to 2,000 characters'] + CustomerRules::messages();
    }
}

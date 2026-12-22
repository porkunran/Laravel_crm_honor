<?php

namespace App\Rules;

use Illuminate\Validation\Rules\Password;

final class PasswordRules
{
    /** @return list<mixed> */
    public static function new(): array
    {
        return ['required', 'string', Password::default(), 'confirmed'];
    }

    /** @return array<string, string> */
    public static function messages(string $field = 'password'): array
    {
        $weak = 'Use at least 10 characters with letters and numbers';

        return [
            "{$field}.required" => 'Enter a new password',
            "{$field}.min" => $weak,
            "{$field}.password.letters" => $weak,
            "{$field}.password.numbers" => $weak,
            "{$field}.confirmed" => 'The two passwords do not match',
        ];
    }
}

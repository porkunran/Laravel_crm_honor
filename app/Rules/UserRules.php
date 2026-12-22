<?php

namespace App\Rules;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Validation\Rule;

final class UserRules
{
    /** @return array<string, list<mixed>> */
    public static function rules(?User $user = null): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email:rfc,filter', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'phone' => ['nullable', 'string', new IndianMobile],
            'whatsapp_phone' => ['nullable', 'string', new IndianMobile],
            'role' => ['required', Rule::enum(RoleName::class)],
            'team_id' => ['nullable', 'integer', Rule::exists('teams', 'id')->whereNull('deleted_at')],
            'takes_new_leads' => ['boolean'],
            'booking_documents' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'name.*' => 'Enter a name of 2 to 100 characters',
            'email.unique' => 'Someone already uses this email',
            'email.*' => 'Enter an email like name@example.com',
            'role.*' => 'Choose a role',
            'team_id.*' => 'Choose a team from the list',
        ];
    }
}

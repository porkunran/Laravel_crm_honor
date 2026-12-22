<?php

namespace App\Rules;

use App\Enums\RoleName;
use App\Models\Team;
use App\Models\User;
use Closure;
use Illuminate\Validation\Rule;

final class TeamRules
{
    /** @return array<string, list<mixed>> */
    public static function rules(?Team $team = null): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100', Rule::unique('teams', 'name')->ignore($team)],
            'manager_id' => ['nullable', 'integer', function (string $attribute, mixed $value, Closure $fail) {
                $canManage = User::query()->whereKey($value)->where('is_active', true)
                    ->role([RoleName::Manager->value, RoleName::Admin->value])->exists();

                if (! $canManage) {
                    $fail('Choose an active manager or admin');
                }
            }],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'name.unique' => 'A team with this name already exists',
            'name.*' => 'Enter a team name of 2 to 100 characters',
        ];
    }
}

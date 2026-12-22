<?php

namespace App\Rules;

use App\Enums\LocalityType;
use App\Models\Locality;
use Closure;
use Illuminate\Validation\Rule;

final class LocalityRules
{
    /** @return array<string, list<mixed>> */
    public static function rules(?int $parentId, ?Locality $locality = null): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100', function (string $attribute, mixed $value, Closure $fail) use ($parentId, $locality) {
                // MySQL treats NULL parents as different, so top-level names need this check too.
                $taken = Locality::withTrashed()->where('parent_id', $parentId)->where('name', $value)
                    ->when($locality, fn ($query) => $query->whereKeyNot($locality->id))->exists();

                if ($taken) {
                    $fail('This name is already in the list');
                }
            }],
            'parent_id' => ['nullable', 'integer', Rule::exists('localities', 'id')->where('type', LocalityType::Corridor->value)],
            'aliases' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'name.required' => 'Enter a name',
            'name.min' => 'Enter a name of 2 to 100 characters',
            'name.max' => 'Enter a name of 2 to 100 characters',
            'parent_id.*' => 'Choose a corridor from the list',
            'aliases.*' => 'Keep other spellings under 500 characters',
        ];
    }
}

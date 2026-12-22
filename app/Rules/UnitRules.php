<?php

namespace App\Rules;

use App\Models\Project;
use Closure;
use Illuminate\Validation\Rule;

/** One unit, typed in the form or read from an Excel row. */
final class UnitRules
{
    /** @return array<string, list<mixed>> */
    public static function rules(?Project $project = null): array
    {
        return [
            'number' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9 \/-]+$/'],
            'tower' => ['nullable', 'string', 'max:20'],
            'floor' => ['nullable', 'integer', 'between:-3,150'],
            'unit_configuration_id' => ['required', 'integer', Rule::exists('unit_configurations', 'id')->where('project_id', $project?->id)->whereNull('deleted_at')],
            'saleable_sqft' => ['required', 'integer', 'between:100,20000'],
            'carpet_sqft' => ['required', 'integer', 'between:100,20000', 'lte:saleable_sqft'],
            'facing_id' => ['nullable', 'integer', MasterDataOptionRules::choice('facing')],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'number.*' => 'Enter a unit number such as B504, using letters, numbers, - and /',
            'tower.*' => 'Enter a tower name of up to 20 characters',
            'floor.*' => 'Enter a floor from -3 to 150',
            'unit_configuration_id.*' => 'Choose the unit type',
            'carpet_sqft.lte' => 'Carpet area can\'t be more than saleable area',
            'carpet_sqft.*' => 'Enter a carpet area from 100 to 20,000 sq ft',
            'saleable_sqft.*' => 'Enter a saleable area from 100 to 20,000 sq ft',
            'facing_id.*' => 'Choose a facing from the list',
        ];
    }

    /**
     * Unit types: sizes from–to and the rate.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, list<mixed>>
     */
    public static function configuration(array $data): array
    {
        $area = ['integer', 'between:100,20000'];
        $notBelow = fn (string $from) => function (string $attribute, mixed $value, Closure $fail) use ($data, $from) {
            if ($value && (int) $value < (int) ($data[$from] ?? 0)) {
                $fail('Check the area range: "to" must be more than "from"');
            }
        };
        $notAboveSaleable = fn (string $saleable) => function (string $attribute, mixed $value, Closure $fail) use ($data, $saleable) {
            if (($data[$saleable] ?? null) && (int) $value > (int) $data[$saleable]) {
                $fail('Carpet area can\'t be more than saleable area');
            }
        };

        return [
            'bhk' => ['required', 'integer', 'between:1,4'],
            'property_type_id' => ['required', 'integer', MasterDataOptionRules::choice('property_type')],
            'facing_id' => ['nullable', 'integer', MasterDataOptionRules::choice('facing')],
            'saleable_min_sqft' => ['required', ...$area],
            'saleable_max_sqft' => ['nullable', ...$area, $notBelow('saleable_min_sqft')],
            'carpet_min_sqft' => ['required', ...$area, $notAboveSaleable('saleable_min_sqft')],
            'carpet_max_sqft' => ['nullable', ...$area, $notBelow('carpet_min_sqft'), $notAboveSaleable(($data['saleable_max_sqft'] ?? null) ? 'saleable_max_sqft' : 'saleable_min_sqft')],
            'rate_per_saleable_sqft' => ['required', 'numeric', 'between:500,50000', 'decimal:0,2'],
            'planned_units' => ['nullable', 'integer', 'between:1,5000'],
        ];
    }

    /** @return array<string, string> */
    public static function configurationMessages(): array
    {
        $area = 'Enter an area from 100 to 20,000 sq ft';
        $messages = ['bhk.*' => 'Choose the number of bedrooms', 'property_type_id.*' => 'Choose the kind of property', 'facing_id.*' => 'Choose a facing from the list', 'rate_per_saleable_sqft.*' => 'Enter a rate from ₹500 to ₹50,000 per sq ft', 'planned_units.*' => 'Enter how many units, from 1 to 5,000'];

        foreach (['saleable_min_sqft', 'saleable_max_sqft', 'carpet_min_sqft', 'carpet_max_sqft'] as $field) {
            foreach (['required', 'integer', 'between'] as $rule) {
                $messages["{$field}.{$rule}"] = $area;
            }
        }

        return $messages;
    }
}

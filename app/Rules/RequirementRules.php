<?php

namespace App\Rules;

use App\Domain\Support\Money;
use Closure;
use Illuminate\Validation\Rule;

/** What a customer is looking for. Budgets are typed text; call values() to get rupees. */
final class RequirementRules
{
    /**
     * @param  array<string, mixed>  $data  the whole form, to compare from and to
     * @return array<string, list<mixed>>
     */
    public static function rules(array $data, bool $budgetRequired = true): array
    {
        $area = ['nullable', 'integer', 'between:100,20000'];

        return [
            'bhk' => ['nullable', 'integer', 'between:1,4'],
            'budget_min' => [$budgetRequired ? 'required_without:budget_max' : 'nullable', 'nullable', new BudgetAmount],
            'budget_max' => ['nullable', new BudgetAmount, function (string $attribute, mixed $value, Closure $fail) use ($data) {
                $minimum = Money::parse($data['budget_min'] ?? null);

                if ($minimum !== null && Money::parse($value) < $minimum) {
                    $fail('Maximum must be more than minimum');
                }
            }],
            'locality_ids' => ['array', 'max:20'],
            'locality_ids.*' => ['integer', Rule::exists('localities', 'id')->whereNull('deleted_at')],
            'area_min_sqft' => $area,
            'area_max_sqft' => [...$area, function (string $attribute, mixed $value, Closure $fail) use ($data) {
                if (($data['area_min_sqft'] ?? null) && (int) $value < (int) $data['area_min_sqft']) {
                    $fail('Check the area range: "to" must be more than "from"');
                }
            }],
            'rate_max' => ['nullable', 'numeric', 'between:500,50000'],
            'purpose_id' => ['nullable', 'integer', MasterDataOptionRules::choice('purpose')],
            'timeline_id' => ['nullable', 'integer', MasterDataOptionRules::choice('timeline')],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'bhk.*' => 'Choose the number of bedrooms',
            'budget_min.required_without' => 'Enter a minimum or maximum budget',
            'locality_ids.*' => 'Choose locations from the list',
            'area_min_sqft.*' => 'Enter an area from 100 to 20,000 sq ft',
            'area_max_sqft.integer' => 'Enter an area from 100 to 20,000 sq ft',
            'area_max_sqft.between' => 'Enter an area from 100 to 20,000 sq ft',
            'rate_max.*' => 'Enter a rate from ₹500 to ₹50,000 per sq ft',
            'purpose_id.*' => 'Choose a purpose from the list',
            'timeline_id.*' => 'Choose a timeline from the list',
            'notes.max' => 'Shorten the note to 2,000 characters',
        ];
    }

    /**
     * Turns validated form values into what is stored: rupees, numbers, and null for blank.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function values(array $data): array
    {
        foreach (['budget_min', 'budget_max'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = Money::parse((string) $data[$field]);
            }
        }

        return array_map(fn (mixed $value) => $value === '' ? null : $value, $data);
    }
}

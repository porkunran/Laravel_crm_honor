<?php

namespace App\Rules;

use App\Enums\CustomFieldEntity;
use App\Enums\CustomFieldType;
use App\Models\CustomFieldDefinition;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class CustomFieldRules
{
    /** These have their own place on a lead, which matching and the reports read. */
    private const BUILT_IN = ['name', 'mobile', 'phone', 'email', 'source', 'project', 'location', 'locality', 'bhk', 'bedrooms', 'budget', 'area', 'price', 'rate', 'stage', 'owner'];

    /**
     * For the admin screen.
     *
     * @return array<string, list<mixed>>
     */
    public static function definition(string $entity, string $type, ?CustomFieldDefinition $definition = null): array
    {
        return [
            'label' => ['bail', 'required', 'string', 'max:60', Rule::unique('custom_field_definitions', 'label')->where('entity', $entity)->ignore($definition), function (string $attribute, mixed $value, Closure $fail) {
                if (in_array(Str::lower(trim((string) $value)), self::BUILT_IN, true)) {
                    $fail('The CRM already has this detail. It is on the lead, its requirement or the contact details.');
                }
            }],
            'entity' => ['required', Rule::enum(CustomFieldEntity::class)],
            'type' => ['required', Rule::enum(CustomFieldType::class)],
            'options' => $type === CustomFieldType::Choice->value ? ['array', 'max:50', function (string $attribute, mixed $value, Closure $fail) {
                $labels = array_filter(array_map(fn (mixed $option) => Str::lower(trim((string) ($option['label'] ?? ''))), (array) $value));

                if (count($labels) < 2) {
                    $fail('Enter at least two choices');
                } elseif (count($labels) !== count(array_unique($labels))) {
                    $fail('Two choices have the same name');
                }
            }] : ['nullable', 'array'],
            'options.*.id' => ['nullable', 'integer'],
            'options.*.label' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public static function definitionMessages(): array
    {
        return [
            'label.unique' => 'There is already a field with that name. Hidden ones count too.',
            'label.*' => 'Enter a name of up to 60 characters',
            'entity.*' => 'Choose leads or customers',
            'type.*' => 'Choose the kind of answer',
            'options.max' => 'A list can have up to 50 choices',
            'options.*.label.*' => 'Shorten this choice to 100 characters',
        ];
    }

    /**
     * For the answers on a lead or customer. All of them are optional.
     *
     * @param  Collection<int, CustomFieldDefinition>  $definitions  with their options
     * @param  array<string, string>  $current  what is saved now, so a choice that was hidden since may stay
     * @return array<string, list<mixed>>
     */
    public static function values(Collection $definitions, array $current = []): array
    {
        return $definitions->mapWithKeys(fn (CustomFieldDefinition $definition) => ["values.{$definition->field()}" => ['nullable', ...match ($definition->type) {
            CustomFieldType::Text => ['string', 'max:255'],
            CustomFieldType::Number => ['numeric', 'between:-9999999999,9999999999', 'decimal:0,2'],
            CustomFieldType::Date => ['date_format:Y-m-d', 'after:1900-01-01', 'before:2200-01-01'],
            CustomFieldType::Choice => [Rule::in(array_keys($definition->choices((int) ($current[$definition->field()] ?? 0))))],
        }]])->all();
    }

    /**
     * @param  Collection<int, CustomFieldDefinition>  $definitions
     * @return array<string, string>
     */
    public static function valueMessages(Collection $definitions): array
    {
        return $definitions->mapWithKeys(fn (CustomFieldDefinition $definition) => ["values.{$definition->field()}.*" => match ($definition->type) {
            CustomFieldType::Text => 'Shorten this to 255 characters',
            CustomFieldType::Number => 'Enter a number, with up to 2 decimals and no commas',
            CustomFieldType::Date => 'Enter a real date',
            CustomFieldType::Choice => 'Choose one from the list',
        }])->all();
    }
}

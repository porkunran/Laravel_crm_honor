<?php

namespace App\Models;

use App\Enums\CustomFieldType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One answer to a custom field, in the column of its type.
 *
 * @property int $id
 * @property int $definition_id
 * @property int|null $lead_id
 * @property int|null $customer_id
 * @property string|null $value_string
 * @property string|null $value_number
 * @property CarbonImmutable|null $value_date
 * @property int|null $value_option_id
 * @property-read CustomFieldDefinition $definition
 * @property-read CustomFieldOption|null $option
 */
#[Fillable(['definition_id', 'lead_id', 'customer_id', 'value_string', 'value_number', 'value_date', 'value_option_id'])]
class CustomFieldValue extends Model
{
    protected function casts(): array
    {
        return ['value_date' => 'immutable_date'];
    }

    /** @return BelongsTo<CustomFieldDefinition, $this> */
    public function definition(): BelongsTo
    {
        return $this->belongsTo(CustomFieldDefinition::class, 'definition_id')->withTrashed();
    }

    /** @return BelongsTo<CustomFieldOption, $this> */
    public function option(): BelongsTo
    {
        return $this->belongsTo(CustomFieldOption::class, 'value_option_id');
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** As a form field holds it: a date as yyyy-mm-dd, a number without ending zeros, a choice as its id. */
    public function input(): string
    {
        return match ($this->definition->type) {
            CustomFieldType::Text => (string) $this->value_string,
            CustomFieldType::Number => self::trimmed((string) $this->value_number),
            CustomFieldType::Date => (string) $this->value_date?->toDateString(),
            CustomFieldType::Choice => (string) $this->value_option_id,
        };
    }

    public function text(): string
    {
        return match ($this->definition->type) {
            CustomFieldType::Date => (string) $this->value_date?->format('d/m/Y'),
            CustomFieldType::Choice => $this->option->label ?? '',
            default => $this->input(),
        };
    }

    private static function trimmed(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }
}

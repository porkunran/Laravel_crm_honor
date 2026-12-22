<?php

namespace App\Enums;

enum CustomFieldType: string
{
    case Text = 'text';
    case Number = 'number';
    case Date = 'date';
    case Choice = 'choice';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Text',
            self::Number => 'Number',
            self::Date => 'Date',
            self::Choice => 'One choice from a list',
        };
    }

    /** The column of custom_field_values that holds an answer of this type. */
    public function column(): string
    {
        return match ($this) {
            self::Text => 'value_string',
            self::Number => 'value_number',
            self::Date => 'value_date',
            self::Choice => 'value_option_id',
        };
    }

    /** Numbers and dates are filtered from–to. */
    public function isRange(): bool
    {
        return $this === self::Number || $this === self::Date;
    }

    /** @return array<string, string> */
    public static function choices(): array
    {
        return array_combine(array_column(self::cases(), 'value'), array_map(fn (self $type) => $type->label(), self::cases()));
    }
}

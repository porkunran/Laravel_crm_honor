<?php

namespace App\Enums;

enum CustomFieldEntity: string
{
    case Lead = 'lead';
    case Customer = 'customer';

    public function label(): string
    {
        return $this === self::Lead ? 'Leads' : 'Customers';
    }

    /** The column of custom_field_values that points at the record. */
    public function column(): string
    {
        return "{$this->value}_id";
    }
}

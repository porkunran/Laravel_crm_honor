<?php

namespace App\Actions\CustomFields;

use App\Domain\Support\ListOrder;
use App\Models\CustomFieldDefinition;

class MoveCustomField
{
    /** Moves a field one place up (-1) or down (+1) among those of the same screen. */
    public function handle(CustomFieldDefinition $definition, int $direction): void
    {
        ListOrder::move(CustomFieldDefinition::query()->where('entity', $definition->entity), $definition, $direction);
    }
}

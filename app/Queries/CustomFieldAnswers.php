<?php

namespace App\Queries;

use App\Enums\CustomFieldEntity;
use App\Models\Customer;
use App\Models\CustomFieldDefinition;
use App\Models\CustomFieldValue;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Collection;

/** The custom fields of a lead or customer and what was answered. */
final class CustomFieldAnswers
{
    /** @return Collection<int, CustomFieldDefinition> */
    public function fields(Lead|Customer|CustomFieldEntity $for): Collection
    {
        $entity = $for instanceof CustomFieldEntity ? $for : ($for instanceof Lead ? CustomFieldEntity::Lead : CustomFieldEntity::Customer);

        return CustomFieldDefinition::query()->shownOn($entity)->with('options')->get();
    }

    /** @return array<string, string|null> every field by its name, null when it was not answered */
    public function texts(Lead|Customer $record): array
    {
        $answers = $this->of($record);

        return $this->fields($record)->mapWithKeys(fn (CustomFieldDefinition $definition) => [$definition->label => $answers->get($definition->id)?->text()])->all();
    }

    /** @return array<string, string> what the form starts with, by form name */
    public function inputs(Lead|Customer $record): array
    {
        $answers = $this->of($record);

        return $this->fields($record)->mapWithKeys(fn (CustomFieldDefinition $definition) => [$definition->field() => (string) $answers->get($definition->id)?->input()])->all();
    }

    /** @return Collection<int, CustomFieldValue> by field */
    private function of(Lead|Customer $record): Collection
    {
        return $record->customFieldValues()->with(['definition', 'option'])->get()->keyBy('definition_id');
    }
}

<?php

namespace App\Actions\CustomFields;

use App\Enums\CustomFieldEntity;
use App\Enums\CustomFieldType;
use App\Models\CustomFieldDefinition;
use App\Models\CustomFieldOption;
use Illuminate\Support\Facades\DB;

/** Adds or changes a custom field. What it is for and its kind of answer are fixed once it exists. */
class SaveCustomField
{
    /** @param  array{label: string, entity: string, type: string, options?: list<array{id?: int|null, label?: string|null}>|null}  $data */
    public function handle(?CustomFieldDefinition $definition, array $data): CustomFieldDefinition
    {
        return DB::transaction(function () use ($definition, $data) {
            $definition ??= new CustomFieldDefinition([
                'entity' => CustomFieldEntity::from($data['entity']), 'type' => CustomFieldType::from($data['type']),
                'sort_order' => (int) CustomFieldDefinition::withTrashed()->where('entity', $data['entity'])->max('sort_order') + 1,
            ]);
            $definition->fill(['label' => trim($data['label'])])->save();

            if ($definition->type === CustomFieldType::Choice) {
                $this->saveOptions($definition, $data['options'] ?? []);
            }

            return $definition;
        });
    }

    /**
     * A choice that was taken off the list is hidden, so records that have it keep it. Typing it again brings it back.
     *
     * @param  array<int, array{id?: int|null, label?: string|null}>  $options
     */
    private function saveOptions(CustomFieldDefinition $definition, array $options): void
    {
        $known = $definition->options()->lockForUpdate()->get()->keyBy('id');
        $kept = [];

        foreach (array_values($options) as $position => $row) {
            $label = trim((string) ($row['label'] ?? ''));

            if ($label !== '') {
                $option = $known->get((int) ($row['id'] ?? 0)) ?? $known->first(fn (CustomFieldOption $option) => mb_strtolower($option->label) === mb_strtolower($label)) ?? $definition->options()->make();
                $option->fill(['label' => $label, 'sort_order' => $position + 1, 'is_active' => true])->save();
                $kept[] = $option->id;
            }
        }

        $definition->options()->whereNotIn('id', $kept)->update(['is_active' => false]);
        $definition->unsetRelation('options');
    }
}

<?php

namespace App\Actions\CustomFields;

use App\Actions\Activities\LogActivity;
use App\Enums\ActivityType;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;
use App\Queries\CustomFieldAnswers;
use Illuminate\Support\Facades\DB;

/** Saves the answers to the custom fields of a lead or customer. An emptied field removes its answer. */
class SaveCustomFieldValues
{
    public function __construct(private readonly CustomFieldAnswers $answers, private readonly LogActivity $log) {}

    /** @param  array<string, string|null>  $values  by the field's form name; fields that are not named stay as they are */
    public function handle(Lead|Customer $record, array $values, User $actor): void
    {
        DB::transaction(function () use ($record, $values, $actor) {
            // One at a time, so two people saving at once cannot both add the first answer.
            $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $before = $this->answers->texts($record);

            foreach ($this->answers->fields($record) as $definition) {
                if (! array_key_exists($definition->field(), $values)) {
                    continue;
                }

                $value = trim((string) $values[$definition->field()]);
                $answer = $record->customFieldValues()->where('definition_id', $definition->id);

                $value === '' ? $answer->delete() : $record->customFieldValues()->updateOrCreate(['definition_id' => $definition->id], [$definition->type->column() => $value]);
            }

            $after = $this->answers->texts($record);
            $changes = array_filter(array_map(fn (string $label) => ($before[$label] ?? null) === $after[$label] ? null : "{$label}: ".($before[$label] ?? 'not given').' → '.($after[$label] ?? 'not given'), array_keys($after)));

            if ($changes) {
                $this->log->handle($record, ActivityType::Details, 'More details changed', $actor, implode("\n", $changes));
            }
        });
    }
}

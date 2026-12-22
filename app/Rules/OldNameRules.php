<?php

namespace App\Rules;

use App\Domain\Imports\OldNames;
use App\Domain\Support\MasterData;
use App\Enums\SystemStage;
use Illuminate\Validation\Rule;

/** Every name of the old CRM needs a place here before its rows can be checked. */
final class OldNameRules
{
    /**
     * @param  array<string, list<array{name: string, rows: int}>>  $toDecide
     * @param  array<string, array<int, array<string, mixed>>>  $choices
     * @return array<string, list<mixed>>
     */
    public static function rules(array $toDecide, array $choices, OldNames $names, MasterData $masterData): array
    {
        $in = fn (string $list) => Rule::in(array_keys($names->options($list)));
        $meanings = $masterData->choices('stage')->pluck('system_meaning', 'id');
        $rules = [];

        foreach ($toDecide as $list => $entries) {
            foreach (array_keys($entries) as $index) {
                if ($list !== 'status') {
                    $rules["choices.{$list}.{$index}.to"] = ['required', 'integer', $in($list)];

                    continue;
                }

                $reasons = match ($meanings[(int) ($choices['status'][$index]['stage'] ?? 0)] ?? null) {
                    SystemStage::Lost => 'lost_reason',
                    SystemStage::Disqualified => 'disqualify_reason',
                    default => null,
                };
                $rules["choices.status.{$index}.stage"] = ['required', 'integer', $in('stage')];
                $rules["choices.status.{$index}.call_status"] = ['nullable', 'integer', $in('call_status')];
                $rules["choices.status.{$index}.reason"] = $reasons ? ['required', 'integer', $in($reasons)] : ['nullable'];
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return ['choices.status.*.stage.*' => 'Choose a stage', 'choices.status.*.reason.*' => 'Choose a reason', 'choices.status.*.call_status.*' => 'Choose from the list', 'choices.*.*.to.*' => 'Choose what this is here'];
    }
}

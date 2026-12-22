<?php

namespace App\Actions\Settings;

use App\Enums\SystemStage;
use App\Models\MasterDataGroup;
use App\Models\MasterDataOption;
use Illuminate\Support\Facades\DB;
use LogicException;

class SaveMasterDataOption
{
    /** Groups whose options are wired to workflow steps: they can be renamed, not extended. */
    public const FIXED_GROUPS = ['call_status', 'call_outcome'];

    /** @param  array{label: string, colour?: string|null, system_meaning?: string|null}  $data */
    public function handle(MasterDataGroup $group, ?MasterDataOption $option, array $data): MasterDataOption
    {
        if ($option === null && in_array($group->key, self::FIXED_GROUPS, true)) {
            throw new LogicException("Options cannot be added to [{$group->key}].");
        }

        return DB::transaction(function () use ($group, $option, $data) {
            $option ??= new MasterDataOption([
                'group_id' => $group->id,
                'sort_order' => (int) $group->options()->withTrashed()->max('sort_order') + 1,
            ]);

            $option->fill(['label' => trim($data['label']), 'colour' => ($data['colour'] ?? null) ?: null]);

            // The meaning of a built-in stage never changes; an added stage maps to one of them.
            if ($group->key === 'stage' && ! $option->isLocked()) {
                $meaning = SystemStage::from((string) ($data['system_meaning'] ?? ''));
                $option->fill(['system_meaning' => $meaning, 'phase' => $meaning->phase()]);
            }

            $option->save();

            return $option;
        });
    }
}

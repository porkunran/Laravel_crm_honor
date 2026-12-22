<?php

namespace App\Actions\Settings;

use App\Models\MasterDataOption;
use Illuminate\Support\Facades\DB;

class MoveMasterDataOption
{
    /** Moves an option one place up (-1) or down (+1) and renumbers the list. */
    public function handle(MasterDataOption $option, int $direction): void
    {
        DB::transaction(function () use ($option, $direction) {
            $ids = MasterDataOption::query()->where('group_id', $option->group_id)
                ->orderBy('sort_order')->orderBy('id')->lockForUpdate()->pluck('id')->all();

            $from = array_search($option->id, $ids, true);
            $to = $from + ($direction <=> 0);

            if ($from === false || ! isset($ids[$to])) {
                return;
            }

            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];

            foreach ($ids as $index => $id) {
                MasterDataOption::query()->whereKey($id)->update(['sort_order' => $index + 1]);
            }

            activity('master_data')->performedOn($option)->event('reordered')->log("Moved {$option->label}");
        });
    }
}

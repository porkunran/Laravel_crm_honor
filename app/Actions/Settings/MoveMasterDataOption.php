<?php

namespace App\Actions\Settings;

use App\Domain\Support\ListOrder;
use App\Models\MasterDataOption;
use Illuminate\Support\Facades\DB;

class MoveMasterDataOption
{
    /** Moves an option one place up (-1) or down (+1) and renumbers the list. */
    public function handle(MasterDataOption $option, int $direction): void
    {
        DB::transaction(function () use ($option, $direction) {
            if (ListOrder::move(MasterDataOption::query()->where('group_id', $option->group_id), $option, $direction)) {
                activity('master_data')->performedOn($option)->event('reordered')->log("Moved {$option->label}");
            }
        });
    }
}

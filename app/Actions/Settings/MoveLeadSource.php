<?php

namespace App\Actions\Settings;

use App\Domain\Support\ListOrder;
use App\Models\LeadSource;
use Illuminate\Support\Facades\DB;

class MoveLeadSource
{
    public function handle(LeadSource $source, int $direction): void
    {
        DB::transaction(function () use ($source, $direction) {
            if (ListOrder::move(LeadSource::query(), $source, $direction)) {
                activity('master_data')->performedOn($source)->event('reordered')->log("Moved {$source->name}");
            }
        });
    }
}

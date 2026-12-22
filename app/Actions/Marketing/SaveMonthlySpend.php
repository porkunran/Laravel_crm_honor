<?php

namespace App\Actions\Marketing;

use App\Models\Campaign;
use App\Models\CampaignSpend;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** What each campaign cost in one month. An empty amount takes the entry away. */
class SaveMonthlySpend
{
    /** @param  array<int, int|null>  $amounts  by campaign */
    public function handle(CarbonImmutable $month, array $amounts, User $actor): void
    {
        $month = $month->startOfMonth();

        DB::transaction(function () use ($month, $amounts, $actor) {
            foreach (Campaign::query()->whereKey(array_keys($amounts))->get() as $campaign) {
                $spend = CampaignSpend::withTrashed()->firstOrNew(['campaign_id' => $campaign->id, 'month' => $month->toDateString()]);
                $amount = $amounts[$campaign->id];

                if ($amount === null) {
                    $spend->exists && ! $spend->trashed() && $spend->delete();

                    continue;
                }

                if ($spend->trashed()) {
                    $spend->restore();
                }

                $spend->fill(['amount' => $amount, 'entered_by' => $actor->id])->save();
            }
        });
    }
}

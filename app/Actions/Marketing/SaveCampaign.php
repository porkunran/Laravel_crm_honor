<?php

namespace App\Actions\Marketing;

use App\Models\Campaign;
use Illuminate\Support\Facades\DB;

/** Adds a campaign or portal package, or changes it. */
class SaveCampaign
{
    /** @param  array{source_id: int|string, name: string, starts_on?: string|null, ends_on?: string|null}  $data */
    public function handle(?Campaign $campaign, array $data): Campaign
    {
        return DB::transaction(function () use ($campaign, $data) {
            $campaign ??= new Campaign;
            $campaign->fill(['name' => trim($data['name']), 'starts_on' => $data['starts_on'] ?? null, 'ends_on' => $data['ends_on'] ?? null]);

            // Leads that name the campaign came from its source, so that no longer changes.
            if (! $campaign->exists) {
                $campaign->source_id = (int) $data['source_id'];
            }

            $campaign->save();

            return $campaign;
        });
    }
}

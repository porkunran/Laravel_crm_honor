<?php

namespace App\Rules;

use App\Models\Campaign;
use Illuminate\Validation\Rule;

final class CampaignRules
{
    /** @return array<string, list<mixed>> */
    public static function rules(?Campaign $campaign, string $sourceId): array
    {
        return [
            'source_id' => ['required', 'integer', Rule::exists('lead_sources', 'id')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:150', Rule::unique('campaigns', 'name')->where('source_id', (int) $sourceId)->ignore($campaign?->id)],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return ['source_id.*' => 'Choose the source this campaign brings leads from', 'name.required' => 'Enter a name', 'name.max' => 'Shorten the name to 150 characters', 'name.unique' => 'This source already has a campaign with this name',
            'starts_on.date_format' => 'Pick a date', 'ends_on.date_format' => 'Pick a date', 'ends_on.after_or_equal' => 'The end must be after the start'];
    }
}

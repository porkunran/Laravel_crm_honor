<?php

namespace App\Actions\Settings;

use App\Models\LeadSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A hidden source is not offered in forms. Leads that arrive from it by themselves still get it. */
class SetLeadSourceActive
{
    public function handle(LeadSource $source, bool $active): void
    {
        DB::transaction(function () use ($source, $active) {
            if (! $active && LeadSource::query()->where('is_active', true)->whereKeyNot($source->id)->lockForUpdate()->doesntExist()) {
                throw ValidationException::withMessages(['source' => 'At least one source must stay, or nobody can add a lead']);
            }

            $source->update(['is_active' => $active]);
        });
    }
}

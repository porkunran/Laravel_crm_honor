<?php

namespace App\Actions\Settings;

use App\Models\LeadSource;
use Illuminate\Support\Facades\DB;

/** Adds or renames a source. Built-in ones are found by their system_key, so a new name changes nothing else. */
class SaveLeadSource
{
    public function handle(?LeadSource $source, string $name): LeadSource
    {
        return DB::transaction(function () use ($source, $name) {
            $source ??= new LeadSource(['sort_order' => (int) LeadSource::withTrashed()->max('sort_order') + 1, 'is_active' => true]);
            $source->fill(['name' => trim($name)])->save();

            return $source;
        });
    }
}

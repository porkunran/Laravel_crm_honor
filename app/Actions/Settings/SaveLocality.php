<?php

namespace App\Actions\Settings;

use App\Enums\LocalityType;
use App\Models\Locality;
use Illuminate\Support\Facades\DB;

class SaveLocality
{
    /** @param  array{name: string, parent_id?: int|null, aliases?: string|null}  $data  aliases separated by commas */
    public function handle(?Locality $locality, array $data): Locality
    {
        return DB::transaction(function () use ($locality, $data) {
            $locality ??= new Locality(['type' => ($data['parent_id'] ?? null) ? LocalityType::Locality : LocalityType::Corridor]);

            $aliases = collect(explode(',', (string) ($data['aliases'] ?? '')))->map(fn (string $alias) => trim($alias))->filter()->unique()->values()->all();

            $locality->fill(['name' => trim($data['name']), 'aliases' => $aliases]);

            // A corridor stays at the top level; a locality can move between corridors.
            if ($locality->type === LocalityType::Locality) {
                $locality->parent_id = $data['parent_id'] ?? $locality->parent_id;
            }

            $locality->save();

            return $locality;
        });
    }
}

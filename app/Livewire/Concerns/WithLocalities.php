<?php

namespace App\Livewire\Concerns;

use App\Models\Locality;

/** Choosing several preferred locations: a search box that adds, and chips that remove. */
trait WithLocalities
{
    /** @var list<int> */
    public array $locality_ids = [];

    public ?int $locality_pick = null;

    public function updatedLocalityPick(?int $value): void
    {
        if ($value && ! in_array($value, $this->locality_ids, true)) {
            $this->locality_ids[] = $value;
        }

        $this->locality_pick = null;
    }

    public function removeLocality(int $id): void
    {
        $this->locality_ids = array_values(array_diff($this->locality_ids, [$id]));
    }

    /** @return array<int, string> corridors read "OMR (all)" */
    protected function localityNames(): array
    {
        return Locality::query()->where('is_active', true)->orderByRaw('coalesce(parent_id, id), parent_id is not null, name')->get()
            ->mapWithKeys(fn (Locality $locality) => [$locality->id => $locality->parent_id ? $locality->name : "{$locality->name} (all)"])->all();
    }
}

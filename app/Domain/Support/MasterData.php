<?php

namespace App\Domain\Support;

use App\Models\MasterDataOption;
use Illuminate\Support\Collection;

/** Finds master-data options by their fixed key, so labels can be renamed freely. */
final class MasterData
{
    /** @var Collection<string, MasterDataOption>|null */
    private ?Collection $byKey = null;

    public function option(string $systemKey): MasterDataOption
    {
        $this->byKey ??= MasterDataOption::withTrashed()->whereNotNull('system_key')->get()->keyBy('system_key');

        return $this->byKey[$systemKey] ?? MasterDataOption::withTrashed()->where('system_key', $systemKey)->firstOrFail();
    }

    /** @return Collection<int, MasterDataOption> the choices people can pick, in their set order */
    public function choices(string $group): Collection
    {
        return MasterDataOption::query()->whereRelation('group', 'key', $group)->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')->get();
    }

    /** @return array<int, string> */
    public function labels(string $group): array
    {
        return $this->choices($group)->pluck('label', 'id')->all();
    }
}

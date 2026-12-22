<?php

namespace App\Actions\Access;

use App\Models\Team;
use Illuminate\Support\Facades\DB;

class SaveTeam
{
    /** @param  array{name: string, manager_id?: int|null}  $data */
    public function handle(?Team $team, array $data): Team
    {
        return DB::transaction(function () use ($team, $data) {
            $team ??= new Team;
            $team->fill(['name' => $data['name'], 'manager_id' => $data['manager_id'] ?? null])->save();

            return $team;
        });
    }
}

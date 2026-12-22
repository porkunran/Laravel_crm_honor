<?php

namespace App\Actions\Projects;

use App\Models\Project;
use Illuminate\Support\Facades\DB;

class SaveProject
{
    /** @param  array{name: string, locality_id?: int|null, status: string, team_ids?: list<int>}  $data */
    public function handle(?Project $project, array $data): Project
    {
        return DB::transaction(function () use ($project, $data) {
            $project ??= new Project;
            $project->fill(['name' => trim($data['name']), 'locality_id' => $data['locality_id'] ?? null, 'status' => $data['status']])->save();
            $project->team()->sync($data['team_ids'] ?? []);

            return $project;
        });
    }
}

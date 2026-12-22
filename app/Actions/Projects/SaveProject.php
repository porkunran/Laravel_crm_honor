<?php

namespace App\Actions\Projects;

use App\Domain\Inventory\UnitTransition;
use App\Events\ProjectChanged;
use App\Models\Project;
use Illuminate\Support\Facades\DB;

/** Adds a project or changes its details. A new one can start as a draft while its units are being entered. */
class SaveProject
{
    private const OPTIONAL = ['address', 'possession_on', 'rera_number', 'commission_type', 'commission_value', 'is_draft'];

    /** @param  array{name: string, locality_id?: int|null, status: string, team_ids?: list<int>, address?: string|null, possession_on?: string|null, rera_number?: string|null, commission_type?: string|null, commission_value?: float|null, is_draft?: bool}  $data */
    public function handle(?Project $project, array $data): Project
    {
        return DB::transaction(function () use ($project, $data) {
            $project ??= new Project;
            $project->fill(['name' => trim($data['name']), 'locality_id' => $data['locality_id'] ?? null, 'status' => $data['status']]
                + array_intersect_key($data, array_flip(self::OPTIONAL)))->save();
            $affectsMatching = $project->wasRecentlyCreated || $project->wasChanged(['locality_id', 'status', 'possession_on', 'is_draft']);

            if (array_key_exists('team_ids', $data)) {
                $project->team()->sync($data['team_ids']);
            }

            UnitTransition::refreshProject($project->id);

            if ($affectsMatching) {
                event(new ProjectChanged($project));
            }

            return $project->refresh();
        });
    }
}

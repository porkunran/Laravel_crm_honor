<?php

namespace App\Domain\Inventory;

use App\Enums\ProjectStatus;
use App\Models\Project;
use Illuminate\Validation\ValidationException;

final class ProjectLock
{
    /** Holds the project while its units or prices change. A closed project is read-only. */
    public static function editable(Project $project): Project
    {
        $project = Project::query()->lockForUpdate()->findOrFail($project->id);

        if ($project->status === ProjectStatus::Closed) {
            throw ValidationException::withMessages(['project' => "{$project->name} is closed, so it can't be changed. Change its status first."]);
        }

        return $project;
    }
}

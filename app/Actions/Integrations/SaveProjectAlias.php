<?php

namespace App\Actions\Integrations;

use App\Domain\Intake\NameMatcher;
use App\Models\Project;
use App\Models\ProjectAlias;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Another name portals and forms use for a project, so their leads land on it. */
class SaveProjectAlias
{
    public function handle(Project $project, string $alias): ProjectAlias
    {
        return DB::transaction(function () use ($project, $alias) {
            $key = NameMatcher::key($alias);

            // Shorter names would turn up inside ordinary words.
            if (mb_strlen($key) < 4) {
                throw ValidationException::withMessages(['alias' => 'Enter a name with at least 4 letters or numbers']);
            }

            $taken = ProjectAlias::query()->where('alias_key', $key)->with('project')->first();

            if ($taken) {
                throw ValidationException::withMessages(['alias' => "This name already belongs to {$taken->project->name}"]);
            }

            return ProjectAlias::create(['project_id' => $project->id, 'alias' => trim($alias), 'alias_key' => $key]);
        });
    }

    /** Leads that already came in under this name keep their project. */
    public function remove(ProjectAlias $alias): void
    {
        $alias->delete();
    }
}

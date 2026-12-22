<?php

namespace App\Actions\Leads;

use App\Actions\Activities\LogActivity;
use App\Domain\Leads\LeadLock;
use App\Enums\ActivityType;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Fills in the project of a lead that came in without one. A lead that has a project keeps it. */
class SetLeadProject
{
    public function __construct(private readonly LogActivity $log) {}

    public function handle(Lead $lead, Project $project, User $actor): Lead
    {
        return DB::transaction(function () use ($lead, $project, $actor) {
            $lead = LeadLock::open($lead);

            if ($lead->project_id !== null) {
                throw ValidationException::withMessages(['project_id' => 'This lead already has a project. Use "Add to another project" instead.']);
            }

            if ($lead->customer->leads()->open()->where('project_id', $project->id)->exists()) {
                throw ValidationException::withMessages(['project_id' => "{$lead->customer->name} already has an open lead for {$project->name}"]);
            }

            $lead->update(['project_id' => $project->id, 'project_unknown' => false]);
            $lead->setRelation('project', $project);
            $this->log->handle($lead, ActivityType::Details, "Project: {$project->name}", $actor);

            return $lead;
        });
    }
}

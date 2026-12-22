<?php

namespace App\Listeners;

use App\Enums\MatchStatus;
use App\Events\BookingCancelled;
use App\Events\LeadCreated;
use App\Events\ProjectChanged;
use App\Events\RequirementChanged;
use App\Events\UnitConfigurationChanged;
use App\Jobs\MatchConfiguration;
use App\Jobs\MatchRequirement;
use App\Models\Project;
use App\Models\ProjectMatch;
use Illuminate\Events\Dispatcher;

/** Starts matching whenever something it depends on changes. */
class KeepMatchesCurrent
{
    public function configuration(UnitConfigurationChanged $event): void
    {
        MatchConfiguration::dispatch($event->configuration->id);
    }

    public function requirement(RequirementChanged $event): void
    {
        MatchRequirement::dispatch($event->requirement->id);
    }

    public function project(ProjectChanged $event): void
    {
        $this->everyType($event->project);
    }

    /** The unit is free again, which may also put a sold-out project back on sale. */
    public function cancelled(BookingCancelled $event): void
    {
        $this->everyType($event->booking->project);
    }

    /** However the lead came about, the customer is now being served for this project. */
    public function lead(LeadCreated $event): void
    {
        if ($event->lead->project_id) {
            ProjectMatch::query()->where('customer_id', $event->lead->customer_id)->where('project_id', $event->lead->project_id)->whereIn('status', [MatchStatus::New, MatchStatus::Contacted])
                ->update(['status' => MatchStatus::Converted, 'converted_lead_id' => $event->lead->id]);
        }
    }

    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return [
            UnitConfigurationChanged::class => 'configuration',
            RequirementChanged::class => 'requirement',
            ProjectChanged::class => 'project',
            BookingCancelled::class => 'cancelled',
            LeadCreated::class => 'lead',
        ];
    }

    private function everyType(Project $project): void
    {
        foreach ($project->configurations()->pluck('id') as $id) {
            MatchConfiguration::dispatch($id);
        }
    }
}

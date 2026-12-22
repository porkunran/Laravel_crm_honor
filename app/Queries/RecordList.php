<?php

namespace App\Queries;

use App\Domain\Reports\Period;
use App\Domain\Reports\ReportScope;
use App\Domain\Support\Money;
use App\Enums\LeadFact;
use App\Enums\Measure;
use App\Models\Booking;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\SiteVisit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/** The exact records behind any number of a report. */
final class RecordList
{
    public function __construct(private readonly LeadFacts $facts) {}

    /**
     * @param  array<string, string>  $facts  by LeadFact value
     * @return Builder<covariant Lead|SiteVisit|Booking|FollowUp>
     */
    public function get(Measure $measure, ReportScope $scope, Period $period, array $facts = []): Builder
    {
        $records = MeasuredRecords::of($measure);
        $query = $records->within($scope, $period);

        foreach ($facts as $fact => $value) {
            $this->facts->filter($query, LeadFact::from($fact), $value);
        }

        $lead = fn (Relation $query) => $query->with(['customer', 'project', 'source', 'owner', 'stage', 'lostReason', 'disqualifyReason']);
        $query->with(match (true) {
            $query->getModel() instanceof Lead => ['customer', 'project', 'source', 'owner', 'stage', 'lostReason', 'disqualifyReason'],
            $query->getModel() instanceof Booking => ['lead' => $lead, 'project'],
            $query->getModel() instanceof SiteVisit => ['lead' => $lead, 'project', 'assignee'],
            default => ['lead' => $lead, 'assignee'],
        });

        return $query->orderBy($records->at, 'desc')->orderByDesc($query->getModel()->getQualifiedKeyName());
    }

    /** @return array{lead: Lead, customer: string, phone: string, project: string, source: string, person: string, at: CarbonImmutable|null, detail: string, url: string|null} */
    public function row(Lead|SiteVisit|Booking|FollowUp $record, Measure $measure, User $viewer): array
    {
        $lead = $record instanceof Lead ? $record : $record->lead;
        $reason = $lead->closeReason();

        [$project, $person, $at, $detail] = match (true) {
            $record instanceof Lead => [$record->projectName(), $record->owner, match ($measure) {
                Measure::Contacted => $record->first_contacted_at,
                Measure::Won, Measure::Lost, Measure::Disqualified => $record->closed_at,
                default => $record->created_at,
            }, $record->stage->label.($reason ? ": {$reason}" : '')],
            $record instanceof SiteVisit => [$record->projectName(), $record->assignee, $measure === Measure::VisitsPlanned ? $record->created_at : $record->scheduled_at, $record->status->label()],
            $record instanceof Booking => [$record->project->name, $lead->owner, $measure === Measure::Cancellations ? $record->cancelled_at : $record->booked_on, "Unit {$record->unit_label}, ".Money::short($record->agreement_value).($record->cancelled_at ? ', cancelled' : '')],
            default => [$lead->projectName(), $record->assignee, $record->due_at, $record->title],
        };

        return [
            'lead' => $lead, 'customer' => $lead->customer->name, 'phone' => $lead->customer->primary_phone, 'project' => $project, 'source' => $lead->source->name,
            'person' => $person->name ?? 'No owner', 'at' => $at, 'detail' => $detail, 'url' => $viewer->can('view', $lead) ? route('leads.show', $lead) : null,
        ];
    }
}

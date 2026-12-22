<?php

namespace App\Queries;

use App\Domain\Reports\Period;
use App\Domain\Reports\ReportScope;
use App\Enums\FollowUpStatus;
use App\Enums\Measure;
use App\Enums\SystemStage;
use App\Enums\VisitStatus;
use App\Models\Booking;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\MasterDataOption;
use App\Models\SiteVisit;
use Illuminate\Database\Eloquent\Builder;

/**
 * The records behind one measure, and the day, person, source and project each counts for. daily_metrics is filled
 * from here and every list behind a number comes from here, so the two cannot disagree. The leads table is always joined.
 */
final readonly class MeasuredRecords
{
    /**
     * @param  Builder<covariant Lead|SiteVisit|Booking|FollowUp>  $query
     * @param  string  $at  the date that decides the day
     */
    private function __construct(public Builder $query, public string $at, public string $user, public string $project, public string $value = '1') {}

    public static function of(Measure $measure): self
    {
        return match ($measure) {
            Measure::Leads => self::leads(Lead::query()),
            Measure::ValidLeads => self::leads(Lead::query()->whereNotIn('leads.stage_id', MasterDataOption::withTrashed()->where('system_meaning', SystemStage::Disqualified)->select('id'))),
            Measure::InTime => self::leads(Lead::query()->whereColumn('leads.first_contacted_at', '<=', 'leads.first_response_due_at')),
            Measure::Late => self::leads(Lead::query()->where(fn (Builder $query) => $query->whereColumn('leads.first_contacted_at', '>', 'leads.first_response_due_at')
                ->orWhere(fn (Builder $query) => $query->whereNull('leads.first_contacted_at')->where('leads.first_response_due_at', '<=', now())))),
            Measure::Contacted => self::leads(Lead::query(), 'leads.first_contacted_at'),
            Measure::Won => self::leads(Lead::query()->withMeaning(SystemStage::Won), 'leads.closed_at'),
            Measure::Lost => self::leads(Lead::query()->withMeaning(SystemStage::Lost), 'leads.closed_at'),
            Measure::Disqualified => self::leads(Lead::query()->withMeaning(SystemStage::Disqualified), 'leads.closed_at'),
            Measure::VisitsPlanned => self::visits(SiteVisit::query(), 'site_visits.created_at'),
            Measure::VisitsDone => self::visits(SiteVisit::query()->where('site_visits.status', VisitStatus::Done)),
            Measure::VisitsMissed => self::visits(SiteVisit::query()->where('site_visits.status', VisitStatus::NoShow)),
            // A booking counts in the month it was made, also when it is cancelled later.
            Measure::Bookings => self::bookings('bookings.booked_on'),
            Measure::BookingValue => self::bookings('bookings.booked_on', 'bookings.agreement_value'),
            Measure::Cancellations => self::bookings('bookings.cancelled_at'),
            // A moved follow-up counts on its new day; one that ended with its lead does not count.
            Measure::FollowUpsDue => self::followUps(FollowUp::query()->whereIn('follow_ups.status', [FollowUpStatus::Open, FollowUpStatus::Done])),
            Measure::FollowUpsDone => self::followUps(FollowUp::query()->where('follow_ups.status', FollowUpStatus::Done)),
            Measure::FollowUpsMissed => self::followUps(FollowUp::query()->where('follow_ups.status', FollowUpStatus::Open)->where('follow_ups.due_at', '<', now())),
        };
    }

    /** @return Builder<covariant Lead|SiteVisit|Booking|FollowUp> */
    public function within(ReportScope $scope, Period $period): Builder
    {
        $query = $this->query->clone()->where($this->at, '>=', $period->from->toDateString())->where($this->at, '<', $period->to->addDay()->toDateString());
        $scope->apply($query, $this->user, 'leads.source_id', $this->project);

        return $query;
    }

    /** @param  Builder<Lead>  $query */
    private static function leads(Builder $query, string $at = 'leads.created_at'): self
    {
        return new self($query, $at, 'leads.owner_id', 'leads.project_id');
    }

    /** @param  Builder<SiteVisit>  $query */
    private static function visits(Builder $query, string $at = 'site_visits.scheduled_at'): self
    {
        return new self($query->join('leads', 'leads.id', '=', 'site_visits.lead_id')->select('site_visits.*'), $at, 'site_visits.assigned_to', 'site_visits.project_id');
    }

    private static function bookings(string $at, string $value = '1'): self
    {
        return new self(Booking::query()->join('leads', 'leads.id', '=', 'bookings.lead_id')->select('bookings.*'), $at, 'leads.owner_id', 'bookings.project_id', $value);
    }

    /** @param  Builder<FollowUp>  $query */
    private static function followUps(Builder $query): self
    {
        return new self($query->join('leads', 'leads.id', '=', 'follow_ups.lead_id')->select('follow_ups.*'), 'follow_ups.due_at', 'follow_ups.assigned_to', 'leads.project_id');
    }
}

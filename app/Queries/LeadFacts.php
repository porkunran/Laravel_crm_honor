<?php

namespace App\Queries;

use App\Domain\Support\Settings;
use App\Enums\LeadFact;
use App\Enums\SystemStage;
use App\Models\Campaign;
use App\Models\LeadSource;
use App\Models\Locality;
use App\Models\MasterDataOption;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Works out each fact about a lead in SQL. The reports group by it and the list behind a figure filters by it,
 * so both always mean the same leads. Works on any query that has the leads table in it.
 */
final class LeadFacts
{
    public const BANDS = ['1' => 'Under ₹30 L', '2' => '₹30–40 L', '3' => '₹40–50 L', '4' => '₹50–75 L', '5' => '₹75 L – 1 Cr', '6' => 'Over ₹1 Cr', '0' => 'Budget not known'];

    /** From an enquiry to a booking. Each step also counts the leads that went further. */
    public const STEPS = [0 => 'Enquired', 1 => 'Contacted', 2 => 'Qualified', 3 => 'Visit planned', 4 => 'Visited', 5 => 'Negotiation', 6 => 'Booked'];

    private const NOT_KNOWN = 'Not known (old CRM)';

    private const SLOW_MINUTES = 120;

    public function __construct(private readonly Settings $settings) {}

    public function sql(LeadFact $fact): string
    {
        return match ($fact) {
            LeadFact::Project => 'ifnull(leads.project_id, 0)',
            LeadFact::Source => 'leads.source_id',
            LeadFact::Person => 'ifnull(leads.owner_id, 0)',
            LeadFact::Reason => 'ifnull(leads.lost_reason_id, 0)',
            LeadFact::Stage => 'ifnull(leads.closed_from_stage_id, 0)',
            LeadFact::Campaign => 'ifnull(leads.campaign_id, 0)',
            LeadFact::Bhk => 'ifnull((select least(needs.bhk, 4) from customer_requirements needs where needs.id = leads.requirement_id), 0)',
            // The most they can spend; the least when that is all they said.
            LeadFact::Band => 'ifnull((select case when coalesce(needs.budget_max, needs.budget_min) is null then 0 when coalesce(needs.budget_max, needs.budget_min) < 3000000 then 1
                when coalesce(needs.budget_max, needs.budget_min) < 4000000 then 2 when coalesce(needs.budget_max, needs.budget_min) < 5000000 then 3
                when coalesce(needs.budget_max, needs.budget_min) < 7500000 then 4 when coalesce(needs.budget_max, needs.budget_min) <= 10000000 then 5 else 6 end
                from customer_requirements needs where needs.id = leads.requirement_id), 0)',
            LeadFact::Response => "case when leads.is_history then 4 when leads.first_contacted_at is null then 0 when {$this->responseMinutes()} <= {$this->settings->integer('leads.first_response_minutes')} then 1 when {$this->responseMinutes()} <= ".self::SLOW_MINUTES.' then 2 else 3 end',
            LeadFact::FollowUps => "if(leads.is_history, 4, (select case when count(*) = 0 then 0 when count(*) <= 2 then 1 when count(*) <= 5 then 2 else 3 end from follow_ups done where done.lead_id = leads.id and done.status = 'done' and done.deleted_at is null))",
            LeadFact::Reached => $this->reached(),
            // One lead can have several of these, so they are only filtered on, never grouped by.
            LeadFact::Place, LeadFact::Objection => throw new LogicException("{$fact->value} is not one value per lead"),
        };
    }

    /** Minutes of working time between the enquiry and the first call or message. */
    public function responseMinutes(): string
    {
        [$opens, $closes] = [60 * $this->settings->integer('hours.start'), 60 * $this->settings->integer('hours.end')];
        $length = $closes - $opens;
        $clock = fn (string $time) => "(to_days({$time}) * {$length} + least(greatest(hour({$time}) * 60 + minute({$time}) + second({$time}) / 60 - {$opens}, 0), {$length}))";

        return "({$clock('leads.first_contacted_at')} - {$clock('leads.created_at')})";
    }

    /** @param  Builder<covariant Model>  $query */
    public function filter(Builder $query, LeadFact $fact, string $value): void
    {
        match ($fact) {
            // 0 stands for customers who named no place.
            LeadFact::Place => (int) $value === 0 ? $query->whereRaw('not exists (select 1 from requirement_localities wanted where wanted.requirement_id = leads.requirement_id)')
                : $query->whereRaw('exists (select 1 from requirement_localities wanted join localities on localities.id = wanted.locality_id where wanted.requirement_id = leads.requirement_id and coalesce(localities.parent_id, localities.id) = ?)', [(int) $value]),
            LeadFact::Objection => $query->whereRaw('exists (select 1 from visit_feedback join objection_visit_feedback raised on raised.visit_feedback_id = visit_feedback.id where visit_feedback.site_visit_id = site_visits.id and visit_feedback.deleted_at is null and raised.objection_id = ?)', [(int) $value]),
            LeadFact::Reached => $query->whereRaw("{$this->sql($fact)} >= ?", [(int) $value]),
            default => $query->whereRaw("{$this->sql($fact)} = ?", [(int) $value]),
        };
    }

    /**
     * What each value of a fact is called.
     *
     * @return array<int, string>
     */
    public function labels(LeadFact $fact): array
    {
        $minutes = $this->settings->integer('leads.first_response_minutes');

        /** @var array<int, string> */
        return match ($fact) {
            LeadFact::Project => Project::withTrashed()->orderBy('name')->pluck('name', 'id')->all() + [0 => 'No project yet'],
            LeadFact::Source => LeadSource::withTrashed()->orderBy('name')->pluck('name', 'id')->all(),
            LeadFact::Person => User::withTrashed()->orderBy('name')->pluck('name', 'id')->all() + [0 => 'No owner'],
            LeadFact::Reason, LeadFact::Stage, LeadFact::Objection => MasterDataOption::withTrashed()->pluck('label', 'id')->all() + [0 => 'Not given'],
            LeadFact::Band => self::BANDS,
            LeadFact::Bhk => [1 => '1 BHK', 2 => '2 BHK', 3 => '3 BHK', 4 => '4+ BHK', 0 => 'Bedrooms not known'],
            LeadFact::Response => [1 => "Within {$minutes} minutes", 2 => 'Within 2 working hours', 3 => 'Later than 2 working hours', 0 => 'Never contacted', 4 => self::NOT_KNOWN],
            LeadFact::FollowUps => [0 => 'None', 1 => '1–2 follow-ups', 2 => '3–5 follow-ups', 3 => '6 or more follow-ups', 4 => self::NOT_KNOWN],
            LeadFact::Reached => self::STEPS,
            LeadFact::Place => Locality::query()->whereNull('parent_id')->pluck('name', 'id')->all() + [0 => 'any location'],
            LeadFact::Campaign => Campaign::withTrashed()->pluck('name', 'id')->all() + [0 => 'No campaign'],
        };
    }

    /** The furthest step, from its history: a lost lead that was visited did reach the visit. */
    private function reached(): string
    {
        $ranks = [SystemStage::Contacted->value => 1, SystemStage::Qualified->value => 2, SystemStage::VisitScheduled->value => 3, SystemStage::VisitDone->value => 4, SystemStage::Negotiation->value => 5, SystemStage::Won->value => 6];
        $rank = 'case stage.system_meaning '.implode(' ', array_map(fn (string $meaning, int $rank) => "when '{$meaning}' then {$rank}", array_keys($ranks), $ranks)).' else 0 end';

        return "greatest(
            ifnull((select max({$rank}) from master_data_options stage where stage.id in (leads.stage_id, leads.closed_from_stage_id)), 0),
            ifnull((select max({$rank}) from lead_status_history history join master_data_options stage on stage.id = history.to_stage_id where history.lead_id = leads.id), 0),
            if(leads.first_contacted_at is null, 0, 1),
            if(exists (select 1 from site_visits seen where seen.lead_id = leads.id and seen.status = 'done' and seen.deleted_at is null), 4, 0),
            if(exists (select 1 from bookings sold where sold.lead_id = leads.id and sold.deleted_at is null), 6, 0))";
    }
}

<?php

namespace App\Actions\Matches;

use App\Domain\Matching\MatchResult;
use App\Domain\Matching\MatchRules;
use App\Domain\Matching\MatchScorer;
use App\Domain\Support\MasterData;
use App\Domain\Support\Settings;
use App\Enums\LocalityType;
use App\Enums\MatchCriterion;
use App\Enums\MatchStatus;
use App\Enums\UnitStatus;
use App\Jobs\MatchConfiguration;
use App\Models\Booking;
use App\Models\CustomerRequirement;
use App\Models\Lead;
use App\Models\ProjectMatch;
use App\Models\UnitConfiguration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Compares what customers need with the unit types on sale and keeps the good matches. Running it again changes
 * nothing that has not changed: scores are updated, new pairs are added, and pairs nobody has acted on are taken
 * away when they no longer fit. What people did about a match (contacted, dismissed, new lead) always stays.
 */
class RunMatching
{
    private const CHUNK = 500;

    private readonly MatchRules $rules;

    public function __construct(private readonly Settings $settings, private readonly MasterData $masterData)
    {
        $this->rules = MatchRules::from($settings);
    }

    /** A unit type is new, or its price, size or project changed. */
    public function forConfiguration(int $configurationId): void
    {
        $configuration = $this->onSale()->find($configurationId);
        $kept = [];

        if ($configuration) {
            $needs = $this->needs()->with(['localities', 'timeline']);
            $this->couldReachThreshold($needs, $configuration);
            $this->withoutProjectOf($needs, $configuration->project_id);
            $needs->chunkById(self::CHUNK, function (Collection $needs) use ($configuration, &$kept) {
                $kept = [...$kept, ...$this->save($needs->map(fn (CustomerRequirement $need) => [$need, $configuration])->all())];
            });
        }

        $this->drop(ProjectMatch::query()->where('unit_configuration_id', $configurationId), 'requirement_id', $kept);
    }

    /**
     * A customer's needs are new or changed.
     *
     * @param  bool  $quiet  what fits today is listed without an alert; what comes on sale later is alerted as usual
     */
    public function forRequirement(int $requirementId, bool $quiet = false): void
    {
        DB::transaction(function () use ($requirementId, $quiet) {
            $this->matchRequirement($requirementId);

            if ($quiet) {
                ProjectMatch::query()->where('requirement_id', $requirementId)->whereNull('notified_at')->update(['notified_at' => now()]);
            }
        });
    }

    private function matchRequirement(int $requirementId): void
    {
        $need = $this->needs()->with(['localities', 'timeline'])->find($requirementId);
        $kept = [];

        if ($need) {
            $busy = Lead::query()->open()->where('customer_id', $need->customer_id)->whereNotNull('project_id')->pluck('project_id')
                ->merge(Booking::query()->active()->where('customer_id', $need->customer_id)->pluck('project_id'));

            $offers = $this->onSale()->whereNotIn('project_id', $busy)->get();
            $kept = $this->save($offers->map(fn (UnitConfiguration $offer) => [$need, $offer])->all(), 'unit_configuration_id');
        }

        $this->drop(ProjectMatch::query()->where('requirement_id', $requirementId), 'unit_configuration_id', $kept);

        // They bought, so nobody needs a reminder about the other projects they were told of.
        if (CustomerRequirement::query()->whereNotNull('fulfilled_by_booking_id')->whereKey($requirementId)->exists()) {
            ProjectMatch::query()->where('requirement_id', $requirementId)->where('status', MatchStatus::Contacted)->update(['remind_at' => null]);
        }
    }

    /** The nightly safety net: every unit type, also those taken off sale since. One queued job each, so no single run is long. */
    public function all(): void
    {
        $this->onSale()->pluck('id')->merge(ProjectMatch::query()->where('status', MatchStatus::New)->distinct()->pluck('unit_configuration_id'))->unique()
            ->each(fn (int $id) => MatchConfiguration::dispatch($id));
    }

    /** @return Builder<UnitConfiguration> types of projects that take enquiries, with a unit left or none entered yet */
    private function onSale(): Builder
    {
        return UnitConfiguration::query()->whereHas('project', fn (Builder $query) => $query->whereNull('projects.deleted_at')->takingEnquiries())
            ->where(fn (Builder $query) => $query->whereDoesntHave('units')->orWhereHas('units', fn (Builder $query) => $query->whereIn('status', [UnitStatus::Available, UnitStatus::Blocked])))
            ->with('project.locality');
    }

    /** @return Builder<CustomerRequirement> of everyone who may be told: not opted out, not bought elsewhere lately, and not a need that a recent booking was for */
    private function needs(): Builder
    {
        $since = now()->subMonthsNoOverflow($this->settings->integer('matching.bought_elsewhere_months'));

        return CustomerRequirement::query()->where('is_active', true)
            ->whereHas('customer', fn (Builder $query) => $query->whereNull('do_not_contact_at'))
            ->whereNotIn('customer_id', Lead::query()->where('lost_reason_id', $this->masterData->option('lost_reason.bought_elsewhere')->id)->where('closed_at', '>', $since)->select('customer_id'))
            ->whereNotExists($this->recentBooking());
    }

    /**
     * A customer who booked lately is matched only on another need. The booked one is normally fulfilled already;
     * when the booked lead had none, whatever was known before the booking counts as booked.
     *
     * @return Builder<Booking>
     */
    private function recentBooking(): Builder
    {
        return Booking::query()->active()->join('leads', 'leads.id', '=', 'bookings.lead_id')->whereColumn('bookings.customer_id', 'customer_requirements.customer_id')
            ->where('bookings.booked_on', '>', now()->subMonthsNoOverflow($this->settings->integer('matching.booked_months'))->toDateString())
            ->where(fn (Builder $query) => $query->whereColumn('leads.requirement_id', 'customer_requirements.id')
                ->orWhere(fn (Builder $query) => $query->whereNull('leads.requirement_id')->whereColumn('customer_requirements.created_at', '<=', 'bookings.created_at')));
    }

    /**
     * Someone already being served for this project, or who booked there, needs no suggestion for it.
     *
     * @param  Builder<CustomerRequirement>  $query
     */
    private function withoutProjectOf(Builder $query, int $projectId): void
    {
        $query->whereNotIn('customer_id', Lead::query()->open()->where('project_id', $projectId)->select('customer_id'))
            ->whereNotIn('customer_id', Booking::query()->active()->where('project_id', $projectId)->select('customer_id'));
    }

    /**
     * Leaves out, in the database, the pairs that cannot reach the threshold even if everything else fits: mostly
     * another corridor together with a wrong budget or size. The scorer decides about the rest.
     *
     * @param  Builder<CustomerRequirement>  $query
     */
    private function couldReachThreshold(Builder $query, UnitConfiguration $offer): void
    {
        $place = $offer->project->locality;
        $corridor = $place?->type === LocalityType::Corridor ? $place->id : ($place->parent_id ?? $place?->id);
        $weight = $this->rules->weight(...);

        $query->whereRaw('(
            if(exists (select 1 from requirement_localities wanted join localities on localities.id = wanted.locality_id where wanted.requirement_id = customer_requirements.id and (localities.id = ? or localities.parent_id = ?)), ?, 0)
            + if(coalesce(budget_min, budget_max) is null or budget_max * ? < ? * 100, 0, ?)
            + if(bhk is null or abs(cast(bhk as signed) - ?) > 1, 0, ?)
            + if(rate_max is null, 0, ?)
            + if(coalesce(area_min_sqft, area_max_sqft) is null, 0, ?)
            + if(timeline_id is null, 0, ?)
        ) >= ?', [
            $corridor, $corridor, $weight(MatchCriterion::Location),
            100 + $this->rules->budgetPercent, $offer->price_min, $weight(MatchCriterion::Budget),
            $offer->bhk, $weight(MatchCriterion::Bhk),
            $weight(MatchCriterion::Rate), $weight(MatchCriterion::Area), $weight(MatchCriterion::Possession),
            $this->rules->threshold,
        ]);
    }

    /**
     * @param  array<int, array{0: CustomerRequirement, 1: UnitConfiguration}>  $pairs
     * @param  'requirement_id'|'unit_configuration_id'  $key
     * @return list<int> the requirements (or unit types) that fit
     */
    private function save(array $pairs, string $key = 'requirement_id'): array
    {
        $scorer = new MatchScorer($this->rules);
        $customers = array_unique(array_map(fn (array $pair) => $pair[0]->customer_id, $pairs));
        $offers = array_unique(array_map(fn (array $pair) => $pair[1]->id, $pairs));
        $kept = [];

        DB::transaction(function () use ($pairs, $key, $scorer, $customers, $offers, &$kept) {
            $known = ProjectMatch::withTrashed()->whereIn('customer_id', $customers)->whereIn('unit_configuration_id', $offers)->orderBy('id')->get()->groupBy(fn (ProjectMatch $match) => "{$match->customer_id}:{$match->unit_configuration_id}");

            foreach ($pairs as [$need, $offer]) {
                $result = $scorer->score($need, $offer);

                if ($result->score < $this->rules->threshold) {
                    continue;
                }

                $earlier = $known->get("{$need->customer_id}:{$offer->id}") ?? new Collection;
                $match = $earlier->firstWhere('requirement_id', $need->id) ?? $this->start($need, $offer, $result, $earlier);
                $match->fill(['score' => $result->score, 'criteria' => $result->criteria]);
                $match->deleted_at = null;
                $match->save();
                $kept[] = (int) $match->{$key};
            }
        });

        return $kept;
    }

    /**
     * "Add to another project" copies a customer's needs. The copy fits the same unit types in the same way, so what was
     * done about the first pair holds for it too: nobody is alerted twice, and a dismissed project does not come back.
     *
     * @param  Collection<int, ProjectMatch>  $earlier
     */
    private function start(CustomerRequirement $need, UnitConfiguration $offer, MatchResult $result, Collection $earlier): ProjectMatch
    {
        $match = new ProjectMatch(['requirement_id' => $need->id, 'unit_configuration_id' => $offer->id, 'customer_id' => $need->customer_id, 'project_id' => $offer->project_id]);
        $same = $earlier->last(fn (ProjectMatch $other) => $other->score === $result->score && array_diff_assoc($other->criteria, $result->criteria) === []);

        return $same ? $match->fill($same->only(['status', 'contacted_at', 'contacted_by', 'dismiss_reason_id', 'converted_lead_id', 'notified_at', 'seen_at', 'snoozed_until', 'remind_at', 'reminded_at'])) : $match;
    }

    /**
     * Pairs nobody has acted on that no longer fit. They are hidden, not erased, so the owner is not alerted again if they come back.
     *
     * @param  Builder<ProjectMatch>  $matches
     * @param  list<int>  $kept
     */
    private function drop(Builder $matches, string $key, array $kept): void
    {
        $gone = array_diff($matches->clone()->where('status', MatchStatus::New)->pluck($key)->all(), $kept);

        foreach (array_chunk($gone, self::CHUNK) as $ids) {
            $matches->clone()->where('status', MatchStatus::New)->whereIn($key, $ids)->delete();
        }
    }
}

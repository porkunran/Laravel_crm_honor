<?php

namespace Database\Seeders;

use App\Actions\Reports\RebuildDailyMetrics;
use App\Domain\Support\MasterData;
use App\Enums\FollowUpStatus;
use App\Enums\FollowUpType;
use App\Enums\UnitStatus;
use App\Enums\VisitStatus;
use App\Models\Booking;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\LeadStatusChange;
use App\Models\Locality;
use App\Models\Project;
use App\Models\SiteVisit;
use App\Models\Team;
use App\Models\Unit;
use App\Models\UnitConfiguration;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * Made-up customers over a few months, to look at the reports with and to test that they add up. The same numbers every time.
 * For a development database only: php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    private const PATH = ['stage.new', 'stage.contacted', 'stage.qualified', 'stage.visit_scheduled', 'stage.visit_done', 'stage.negotiation', 'stage.won'];

    private const REASONS = ['budget_mismatch', 'budget_mismatch', 'budget_mismatch', 'no_matching_project', 'no_matching_project', 'location', 'not_responding', 'possession_date', 'bought_elsewhere'];

    private const FIRST_NAMES = ['Priya', 'Karthik', 'Lakshmi', 'Suresh', 'Divya', 'Arun', 'Meena', 'Vijay', 'Anitha', 'Ramesh', 'Kavya', 'Senthil', 'Deepa', 'Prakash', 'Nithya', 'Ganesh'];

    private const LAST_NAMES = ['Raman', 'Iyer', 'Subramani', 'Natarajan', 'Krishnan', 'Balaji', 'Murugan', 'Srinivasan', 'Pillai', 'Rajan'];

    private MasterData $masterData;

    private Randomizer $random;

    public function run(MasterData $masterData, int $leads = 240, int $days = 120): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data must not go into the live database');
        }

        $this->masterData = $masterData;
        // Its own generator: Faker draws from mt_rand too, and would change these numbers.
        $this->random = new Randomizer(new Mt19937(2027));

        DB::transaction(function () use ($leads, $days) {
            [$people, $projects, $campaigns] = [$this->people(), $this->projects(), $this->campaigns()];
            $sources = LeadSource::query()->whereIn('system_key', ['website', 'walk_in', '99acres', 'magicbricks', 'facebook_ad', 'referral', 'channel_partner'])->orderBy('id')->get()->all();
            $places = Locality::query()->whereNotNull('parent_id')->orderBy('id')->limit(6)->pluck('id')->all();

            for ($number = 1; $number <= $leads; $number++) {
                $at = CarbonImmutable::today()->subDays(intdiv(($leads - $number) * $days, $leads))->setTime($this->random->getInt(9, 18), $this->random->getInt(0, 59));

                if ($at->lt(now()->subMinutes(5))) {
                    $this->lead($number, $at, $this->pick($people), $this->pick($projects), $this->pick($sources), $campaigns, $places);
                }
            }
        });

        app(RebuildDailyMetrics::class)->handle();
    }

    /**
     * @param  array<int, Campaign>  $campaigns  by source
     * @param  list<int>  $places
     */
    private function lead(int $number, CarbonImmutable $at, User $owner, Project $project, LeadSource $source, array $campaigns, array $places): void
    {
        $customer = $this->old(new Customer(['name' => $this->pick(self::FIRST_NAMES).' '.$this->pick(self::LAST_NAMES), 'primary_phone' => '+9190000'.str_pad((string) $number, 5, '0', STR_PAD_LEFT), 'email' => $number % 3 ? "customer{$number}@example.com" : null, 'owner_id' => $owner->id]), $at);
        $budget = $this->pick([2_800_000, 3_600_000, 4_200_000, 4_800_000, 6_500_000, 9_000_000]);
        $need = $customer->requirements()->create(['bhk' => $this->pick([2, 2, 2, 3, 3, 1]), 'budget_max' => $budget, 'timeline_id' => $this->option('timeline.within_3_months')]);
        $need->localities()->sync([$this->pick($places)]);

        // Older leads have had time to end; recent ones are mostly still open.
        $isOld = $at->lt(now()->subDays(25));
        $reached = $this->pick([0, 1, 1, 1, 2, 2, 3, 4, 4, 5, 6]);
        $reached = $isOld ? max(1, $reached) : min($reached, 5);
        $end = $reached === 6 ? 'won' : ($isOld && $number % 9 ? ($number % 13 === 0 ? 'disqualified' : 'lost') : null);
        $firstContact = $reached >= 1 ? $at->addMinutes($this->pick([4, 9, 12, 14, 40, 95, 300])) : null;
        $closedAt = $end ? $at->addDays($this->random->getInt(5, 20))->min(now()->subMinute()) : null;
        $stageKey = $end ? "stage.{$end}" : self::PATH[$reached];

        $lead = $this->old(new Lead([
            'customer_id' => $customer->id, 'requirement_id' => $need->id, 'project_id' => $project->id, 'source_id' => $source->id, 'campaign_id' => ($campaigns[$source->id] ?? null)?->id, 'owner_id' => $owner->id,
            'stage_id' => $this->option($stageKey), 'stage_changed_at' => $closedAt ?? $at, 'first_response_due_at' => $at->addMinutes(15), 'first_contacted_at' => $firstContact?->min(now()), 'last_activity_at' => $closedAt ?? $at->addDays(3)->min(now()),
            'closed_at' => $closedAt, 'closed_from_stage_id' => $end ? $this->option(self::PATH[min($reached, 5)]) : null,
            'lost_reason_id' => $end === 'lost' ? $this->option('lost_reason.'.$this->pick(self::REASONS)) : null, 'disqualify_reason_id' => $end === 'disqualified' ? $this->option('disqualify_reason.spam') : null,
        ]), $at);

        foreach (array_slice(self::PATH, 0, min($reached, 5) + 1) as $step => $key) {
            $this->old(new LeadStatusChange(['lead_id' => $lead->id, 'from_stage_id' => $step ? $this->option(self::PATH[$step - 1]) : null, 'to_stage_id' => $this->option($key), 'changed_by' => $owner->id]), $at->addHours($step));
        }

        for ($round = 1; $round <= $this->random->getInt(1, 6) && $reached >= 1; $round++) {
            $this->followUp($lead, $at->addDays($round), FollowUpStatus::Done);
        }

        if (! $end) {
            $this->followUp($lead, CarbonImmutable::today()->addDays($this->random->getInt(-2, 4))->setTime($this->random->getInt(9, 19), 0), FollowUpStatus::Open);
        }

        if ($reached >= 4) {
            $this->visit($lead, $at->addDays(4)->setTime(11, 0)->min(now()->subHour()), $number % 7 ? VisitStatus::Done : VisitStatus::NoShow);
        }

        if ($end === 'won') {
            $this->booking($lead, $project, $closedAt, $number % 3 === 0);
        }
    }

    private function followUp(Lead $lead, CarbonImmutable $due, FollowUpStatus $status): void
    {
        if ($status === FollowUpStatus::Done && $due->isFuture()) {
            return;
        }

        $this->old(new FollowUp(['lead_id' => $lead->id, 'customer_id' => $lead->customer_id, 'assigned_to' => $lead->owner_id, 'type' => FollowUpType::Call, 'title' => 'Follow-up call', 'due_at' => $due, 'status' => $status, 'closed_at' => $status === FollowUpStatus::Done ? $due : null]), $due->subDay()->min(now()));
    }

    private function visit(Lead $lead, CarbonImmutable $when, VisitStatus $status): void
    {
        $visit = $this->old(new SiteVisit(['lead_id' => $lead->id, 'customer_id' => $lead->customer_id, 'project_id' => $lead->project_id, 'assigned_to' => $lead->owner_id, 'scheduled_at' => $when, 'status' => $status, 'closed_at' => $when]), $when->subDays(2));

        if ($status === VisitStatus::Done) {
            $feedback = $visit->feedback()->create(['interest' => $this->pick(['hot', 'warm', 'cold']), 'next_step' => 'negotiation', 'created_by' => $lead->owner_id]);
            $feedback->objections()->sync([$this->option('objection.'.$this->pick(['price', 'price', 'location', 'size']))]);
        }
    }

    private function booking(Lead $lead, Project $project, CarbonImmutable $on, bool $cancelled): void
    {
        $unit = $project->units()->where('status', UnitStatus::Available)->orderBy('id')->first();
        $unit?->update(['status' => $cancelled ? UnitStatus::Available : UnitStatus::Booked]);

        $this->old(new Booking(['lead_id' => $lead->id, 'customer_id' => $lead->customer_id, 'project_id' => $project->id, 'unit_id' => $unit?->id, 'booked_by' => $lead->owner_id, 'unit_label' => $unit->number ?? "X{$lead->id}", 'agreement_value' => 4_000_000 + 100_000 * $this->random->getInt(0, 20),
            'booking_amount' => 200_000, 'booked_on' => $on->toDateString(), 'cancelled_at' => $cancelled ? $on->addDays(2)->min(now()) : null, 'cancel_reason' => $cancelled ? 'Loan refused' : null]), $on);
    }

    /** @return list<User> */
    private function people(): array
    {
        $manager = User::factory()->manager()->create(['name' => 'Suresh Kumar', 'email' => 'manager@example.com']);
        $team = Team::factory()->managedBy($manager)->create(['name' => 'Chennai South']);

        return array_map(fn (string $name) => User::factory()->executive($team)->create(['name' => $name, 'email' => strtolower(explode(' ', $name)[0]).'@example.com']), ['Priya Raman', 'Arjun Das', 'Kavitha S']);
    }

    /** @return list<Project> */
    private function projects(): array
    {
        $places = Locality::query()->whereNotNull('parent_id')->orderBy('id')->limit(3)->pluck('id')->all();

        return array_map(function (string $name, int $place) {
            $type = UnitConfiguration::factory()->create(['project_id' => Project::factory()->create(['name' => $name, 'locality_id' => $place, 'possession_on' => today()->addMonths(10)])->id]);

            for ($number = 1; $number <= 40; $number++) {
                Unit::factory()->of($type)->create(['number' => 'A'.(100 + $number)]);
            }

            return $type->project;
        }, ['Skyline Heights', 'Green Court', 'Lake View'], $places);
    }

    /** @return array<int, Campaign> one for each source we pay */
    private function campaigns(): array
    {
        $campaigns = [];

        foreach (['facebook_ad' => 'OMR 2 BHK June', '99acres' => 'Gold package', 'magicbricks' => 'Owner plus'] as $source => $name) {
            $campaign = Campaign::create(['source_id' => LeadSource::query()->where('system_key', $source)->value('id'), 'name' => $name, 'starts_on' => today()->subMonths(4)->startOfMonth()]);
            // Only adverts name their campaign on each lead; a portal package does not.
            $source === 'facebook_ad' && $campaigns[$campaign->source_id] = $campaign;

            for ($back = 0; $back <= 4; $back++) {
                $campaign->spend()->create(['month' => today()->startOfMonth()->subMonths($back), 'amount' => 10_000 * $this->random->getInt(2, 6)]);
            }
        }

        return $campaigns;
    }

    /**
     * Saved as if it was entered then.
     *
     * @template T of Model
     *
     * @param  T  $record
     * @return T
     */
    private function old(Model $record, CarbonImmutable $at): Model
    {
        $record->forceFill($record->getUpdatedAtColumn() ? ['created_at' => $at, 'updated_at' => $at] : ['created_at' => $at])->save();

        return $record;
    }

    private function option(string $key): int
    {
        return $this->masterData->option($key)->id;
    }

    /**
     * @template T
     *
     * @param  non-empty-list<T>  $from
     * @return T
     */
    private function pick(array $from): mixed
    {
        return $from[$this->random->getInt(0, count($from) - 1)];
    }
}

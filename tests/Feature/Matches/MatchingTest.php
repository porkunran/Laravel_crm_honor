<?php

use App\Actions\Bookings\CancelBooking;
use App\Actions\Customers\SaveRequirement;
use App\Actions\Customers\SetDoNotContact;
use App\Actions\Inventory\RemoveUnitConfiguration;
use App\Actions\Leads\AddLeadToAnotherProject;
use App\Actions\Leads\CloseLead;
use App\Actions\Matches\RunMatching;
use App\Actions\Matches\SendMatchAlerts;
use App\Actions\Matches\UpdateMatch;
use App\Actions\Settings\UpdateSettings;
use App\Domain\Matching\MatchRules;
use App\Domain\Matching\MatchScorer;
use App\Domain\Support\Settings;
use App\Enums\AlertKind;
use App\Enums\LocalityType;
use App\Enums\MatchStatus;
use App\Enums\ProjectStatus;
use App\Enums\SystemStage;
use App\Enums\UnitStatus;
use App\Events\ProjectChanged;
use App\Events\UnitConfigurationChanged;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\CustomerRequirement;
use App\Models\Lead;
use App\Models\Locality;
use App\Models\MasterDataOption;
use App\Models\Project;
use App\Models\ProjectMatch;
use App\Models\UnitConfiguration;
use App\Models\User;
use App\Notifications\LeadAlert;
use Illuminate\Support\Facades\Notification;

/** A past customer whose needs fit the standard project (2 BHK, ₹40–44 L), with their lead lost. */
function pastCustomer(?User $owner = null, string $reason = 'lost_reason.budget_mismatch', array $needs = []): Customer
{
    $lead = Lead::factory()->ownedBy($owner ?? executive())->create(['project_id' => null]);
    $lead->requirement->forceFill($needs + ['bhk' => 2, 'budget_max' => 4_500_000, 'budget_min' => null])->save();
    $lead->requirement->localities()->sync([Locality::query()->where('type', LocalityType::Locality)->value('id')]);
    app(CloseLead::class)->handle($lead, SystemStage::Lost, ['reason_id' => option($reason)->id], $lead->owner);

    return $lead->customer->refresh();
}

function runMatching(): void
{
    app()->forgetScopedInstances();
    app(RunMatching::class)->all();
}

beforeEach(function () {
    [$this->manager, $this->priya] = managerWithExecutive();
});

test('a new unit type finds past customers, and each change keeps the matches current', function () {
    $customer = pastCustomer($this->priya);
    $project = projectWithUnits('A101');
    $type = $project->configurations()->first();
    event(new UnitConfigurationChanged($type));

    $match = ProjectMatch::sole();
    expect($match->customer_id)->toBe($customer->id)->and($match->score)->toBe(75)->and($match->criteria)->toMatchArray(['location' => 'yes', 'budget' => 'yes', 'bhk' => 'yes', 'rate' => 'unknown']);

    // Now too expensive and no longer the same size: the match goes.
    $type->update(['price_min' => 9_000_000, 'price_max' => 9_500_000, 'bhk' => 4]);
    event(new UnitConfigurationChanged($type));
    expect(ProjectMatch::count())->toBe(0);

    // The customer now wants just that, and the same row comes back.
    app(SaveRequirement::class)->handle($customer, $customer->requirements()->first(), ['bhk' => 4, 'budget_max' => 9_500_000, 'locality_ids' => [$project->locality_id]], $this->priya);
    expect(ProjectMatch::sole()->id)->toBe($match->id);

    app(RemoveUnitConfiguration::class)->handle(tap($type, fn () => $type->units()->forceDelete()), $this->manager);
    expect(ProjectMatch::count())->toBe(0);
});

test('only what can be sold now is matched', function (Closure $change, bool $matches) {
    pastCustomer($this->priya);
    $project = projectWithUnits('A101');
    $change($project);
    runMatching();

    expect(ProjectMatch::exists())->toBe($matches);
})->with([
    'a free unit' => [fn () => null, true],
    'blocked for someone' => [fn (Project $project) => $project->units()->update(['status' => UnitStatus::Blocked]), true],
    'no units entered yet' => [fn (Project $project) => $project->units()->forceDelete(), true],
    'every unit booked' => [fn (Project $project) => $project->units()->update(['status' => UnitStatus::Booked]), false],
    'still a draft' => [fn (Project $project) => $project->update(['is_draft' => true]), false],
    'handed over' => [fn (Project $project) => $project->update(['status' => ProjectStatus::Handover]), false],
    'pre-launch' => [fn (Project $project) => $project->update(['status' => ProjectStatus::PreLaunch]), true],
]);

test('people who should not be told are left out', function () {
    $project = projectWithUnits('A101', 'A102');
    $close = fn (Customer $customer, string $when) => $customer->leads()->update(['closed_at' => $when]);

    app(SetDoNotContact::class)->handle(pastCustomer($this->priya), true, $this->priya);
    pastCustomer($this->priya, 'lost_reason.bought_elsewhere');
    pastCustomer($this->priya)->requirements()->update(['is_active' => false]);
    $working = pastCustomer($this->priya);
    Lead::factory()->ownedBy($this->priya)->create(['customer_id' => $working->id, 'project_id' => $project->id]);
    $booked = pastCustomer($this->priya);
    book(Lead::factory()->ownedBy($this->priya)->create(['customer_id' => $booked->id, 'project_id' => $project->id]), ['unit_id' => $project->units()->value('id')], $this->priya);
    runMatching();
    expect(ProjectMatch::count())->toBe(0);

    // Bought elsewhere over a year ago, or lost for any other reason: they may be looking again.
    $again = pastCustomer($this->priya, 'lost_reason.bought_elsewhere');
    $close($again, now()->subMonths(13)->toDateTimeString());
    $lost = pastCustomer($this->priya);
    runMatching();
    expect(ProjectMatch::pluck('customer_id')->sort()->values()->all())->toBe([$again->id, $lost->id]);
});

test('a match nobody acted on disappears when the customer opts out', function () {
    $customer = pastCustomer($this->priya);
    projectWithUnits('A101');
    runMatching();
    expect(ProjectMatch::count())->toBe(1);

    app(SetDoNotContact::class)->handle($customer, true, $this->priya);
    runMatching();
    expect(ProjectMatch::count())->toBe(0);
});

test('a cancelled booking puts the unit back on sale and matches again', function () {
    $project = projectWithUnits('A101');
    $booking = book(Lead::factory()->ownedBy($this->priya)->create(['project_id' => $project->id]), ['unit_id' => $project->units()->value('id')], $this->priya);
    $customer = pastCustomer($this->priya);
    runMatching();
    expect(ProjectMatch::count())->toBe(0);

    app(CancelBooking::class)->handle($booking, ['reason' => 'Loan refused', 'refund_amount' => 0], $this->manager);
    expect(ProjectMatch::pluck('customer_id'))->toContain($customer->id);
});

test('publishing a project or moving it matches its unit types', function () {
    pastCustomer($this->priya);
    $project = projectWithUnits('A101');
    event(new ProjectChanged($project));
    expect(ProjectMatch::count())->toBe(1);
});

test('the database pre-filter loses no match the scorer would find', function () {
    mt_srand(7);
    $places = Locality::query()->pluck('id')->all();
    $months = MasterDataOption::query()->where('system_key', 'like', 'timeline.%')->pluck('id')->all();
    $pick = fn (array $from) => $from[mt_rand(0, count($from) - 1)];

    $needs = Customer::factory()->count(150)->create(['owner_id' => $this->priya->id])->map(function (Customer $customer) use ($pick, $places, $months) {
        $need = $customer->requirements()->create([
            'bhk' => $pick([null, 1, 2, 3, 4]), 'budget_min' => $pick([null, 3_000_000, 6_000_000]), 'budget_max' => $pick([null, 3_800_000, 4_500_000, 7_000_000]),
            'rate_max' => $pick([null, 3900, 4000, 6000]), 'area_min_sqft' => $pick([null, 900, 1150]), 'area_max_sqft' => $pick([null, 1200, 2000]), 'timeline_id' => $pick([null, ...$months]),
        ]);
        $need->localities()->sync(array_unique([$pick($places), $pick($places)]));

        return $need->load(['localities', 'timeline']);
    });

    $types = collect(range(1, 8))->map(fn (int $number) => UnitConfiguration::factory()->create([
        'project_id' => Project::factory()->create(['locality_id' => $pick($places), 'possession_on' => $pick([null, today()->addMonths(3), today()->addYears(3)])])->id,
        'bhk' => $pick([1, 2, 3, 4]), 'price_min' => $price = $pick([3_500_000, 4_200_000, 7_500_000]), 'price_max' => $price + 300_000,
    ])->load('project.locality'));

    $scorer = new MatchScorer(MatchRules::from(app(Settings::class)));
    $expected = $needs->flatMap(fn (CustomerRequirement $need) => $types->map(fn (UnitConfiguration $type) => ["{$need->id}:{$type->id}", $scorer->score($need, $type)->score]))->filter(fn (array $pair) => $pair[1] >= 60)->mapWithKeys(fn (array $pair) => [$pair[0] => $pair[1]])->sortKeys();

    ProjectMatch::query()->forceDelete();
    runMatching();
    $found = ProjectMatch::all()->mapWithKeys(fn (ProjectMatch $match) => ["{$match->requirement_id}:{$match->unit_configuration_id}" => $match->score])->sortKeys();

    expect($expected->count())->toBeGreaterThan(30)->and($found->all())->toBe($expected->all());

    // Matching one customer at a time gives the same answer.
    ProjectMatch::query()->forceDelete();
    $needs->each(fn (CustomerRequirement $need) => app(RunMatching::class)->forRequirement($need->id));
    expect(ProjectMatch::count())->toBe($expected->count());
});

test('the owner is alerted once for each project, and never again for the same pair', function () {
    Notification::fake();
    $first = pastCustomer($this->priya);
    $second = pastCustomer($this->priya);
    $project = projectWithUnits('A101');
    runMatching();

    // More matches may still be on their way.
    app(SendMatchAlerts::class)->handle();
    Notification::assertNotSentTo($this->priya, LeadAlert::class, fn (LeadAlert $alert) => $alert->kind === AlertKind::Matches);

    $this->travel(2)->minutes();
    app(SendMatchAlerts::class)->handle();
    app(SendMatchAlerts::class)->handle();
    $alerts = Notification::sent($this->priya, LeadAlert::class, fn (LeadAlert $alert) => $alert->kind === AlertKind::Matches);
    expect($alerts)->toHaveCount(1)->and($alerts->first()->title)->toBe("{$project->name} fits 2 of your customers")->and($alerts->first()->kind->isUrgent())->toBeTrue();

    // The matches go and come back: still the same pairs.
    $type = $project->configurations()->first();
    $type->update(['price_min' => 9_000_000, 'bhk' => 4]);
    runMatching();
    $type->update(['price_min' => 4_000_000, 'bhk' => 2]);
    runMatching();
    $this->travel(20)->minutes();
    app(SendMatchAlerts::class)->handle();
    expect(ProjectMatch::count())->toBe(2)->and(Notification::sent($this->priya, LeadAlert::class, fn (LeadAlert $alert) => $alert->kind === AlertKind::Matches))->toHaveCount(1);
});

test('matches of someone who left go to their manager', function () {
    Notification::fake();
    pastCustomer($this->priya);
    $this->priya->update(['is_active' => false]);
    projectWithUnits('A101');
    runMatching();
    $this->travel(2)->minutes();
    app(SendMatchAlerts::class)->handle();

    Notification::assertSentTo($this->manager, LeadAlert::class, fn (LeadAlert $alert) => $alert->kind === AlertKind::Matches);
    Notification::assertNotSentTo($this->priya, LeadAlert::class);
});

test('a dismissed project does not come back through a copy of the same needs', function () {
    $customer = pastCustomer($this->priya);
    $project = projectWithUnits('A101');
    runMatching();
    app(UpdateMatch::class)->dismiss(ProjectMatch::sole(), option('dismiss_reason.poor_fit'), $this->priya);

    app(AddLeadToAnotherProject::class)->handle($customer->leads()->first(), Project::factory()->create(), $this->priya);
    expect(ProjectMatch::where('project_id', $project->id)->pluck('status')->all())->toBe([MatchStatus::Dismissed, MatchStatus::Dismissed]);
});

test('an enquiry that arrives by itself also closes the match', function () {
    $customer = pastCustomer($this->priya);
    $project = projectWithUnits('A101');
    runMatching();
    $lead = enquire(['mobile' => $customer->primary_phone, 'project_id' => $project->id], $this->priya);

    expect(ProjectMatch::where('converted_lead_id', $lead->id)->sole()->status)->toBe(MatchStatus::Converted);
});

/** A lead of this customer that is booked in a project of its own. */
function buy(Customer $customer, ?Lead $lead = null, array $data = []): Booking
{
    $lead ??= $customer->leads()->latest('id')->firstOrFail();
    $sold = projectWithUnits('S1');
    $lead->update(['project_id' => $sold->id]);

    return book($lead, $data + ['unit_id' => $sold->units()->value('id')], $lead->owner);
}

/** An open lead whose need fits the standard project. */
function buyer(User $owner): Lead
{
    $lead = Lead::factory()->ownedBy($owner)->create(['project_id' => null]);
    $lead->requirement->forceFill(['bhk' => 2, 'budget_max' => 4_500_000])->save();
    $lead->requirement->localities()->sync([Locality::query()->where('type', LocalityType::Locality)->value('id')]);

    return $lead;
}

test('a booking fulfils the need it was for, with its copies, and the customer stops matching', function () {
    $other = projectWithUnits('A101');
    $lead = buyer($this->priya);
    app(AddLeadToAnotherProject::class)->handle($lead, Project::factory()->create(['is_draft' => true]), $this->priya);
    runMatching();
    expect(ProjectMatch::where('project_id', $other->id)->count())->toBe(2);
    app(UpdateMatch::class)->contacted(ProjectMatch::where('project_id', $other->id)->firstOrFail(), $this->priya);

    $booking = buy($lead->customer, $lead);
    expect($lead->customer->requirements()->pluck('fulfilled_by_booking_id')->all())->toBe([$booking->id, $booking->id])
        ->and($lead->customer->requirements()->where('is_active', true)->exists())->toBeFalse()
        ->and(ProjectMatch::where('project_id', $other->id)->whereNotNull('remind_at')->exists())->toBeFalse();

    // Nothing new, now or after the 12 months: the need itself is met.
    ProjectMatch::query()->forceDelete();
    runMatching();
    $this->travel(13)->months();
    runMatching();
    expect(ProjectMatch::where('customer_id', $lead->customer_id)->exists())->toBeFalse();
});

test('an investor\'s second need keeps matching, and a new lead from it copies that need', function () {
    $lead = buyer($this->priya);
    $second = $lead->requirement->replicate()->fill(['bhk' => 3]);
    $second->save();
    $second->localities()->sync($lead->requirement->localities->modelKeys());
    $booking = buy($lead->customer, $lead);
    $project = projectWithUnits('A101');
    $project->configurations()->update(['bhk' => 3]);
    runMatching();

    $match = ProjectMatch::where('project_id', $project->id)->sole();
    expect($match->requirement_id)->toBe($second->id)->and($second->fresh()->fulfilled_by_booking_id)->toBeNull();

    $new = app(UpdateMatch::class)->convert($match, $this->priya);
    expect($new->requirement->bhk)->toBe(3)->and($new->requirement->is_active)->toBeTrue()->and($new->requirement->fulfilled_by_booking_id)->toBeNull()->and($new->previous_lead_id)->toBe($booking->lead_id);
});

test('cancelling the booking makes the need active and matches it again', function () {
    $lead = buyer($this->priya);
    $booking = buy($lead->customer, $lead);
    $project = projectWithUnits('A101');
    runMatching();
    expect(ProjectMatch::where('project_id', $project->id)->exists())->toBeFalse();

    app(CancelBooking::class)->handle($booking, ['reason' => 'Loan refused', 'refund_amount' => 0], $this->manager);
    expect($lead->requirement->fresh()->is_active)->toBeTrue()->and($lead->requirement->fresh()->fulfilled_by_booking_id)->toBeNull()
        ->and(ProjectMatch::where('project_id', $project->id)->sole()->customer_id)->toBe($lead->customer_id);
});

test('a recent buyer is left out for the months in the settings, unless they have another need', function () {
    $lead = buyer($this->priya);
    $need = $lead->requirement;
    // The booked lead does not say which need it was for, so nothing can be marked as fulfilled.
    $lead->update(['requirement_id' => null]);
    buy($lead->customer, $lead);
    $project = projectWithUnits('A101');
    $found = fn () => ProjectMatch::where('project_id', $project->id)->pluck('requirement_id')->all();

    expect($need->fresh()->is_active)->toBeTrue();
    runMatching();
    expect($found())->toBe([]);

    app(UpdateSettings::class)->handle(['matching.booked_months' => 3], admin());
    $this->travel(4)->months();
    runMatching();
    expect($found())->toBe([$need->id]);

    app(UpdateSettings::class)->handle(['matching.booked_months' => 12], admin());
    runMatching();
    expect($found())->toBe([]);

    $this->travel(1)->minutes();
    $another = $need->replicate();
    $another->save();
    $another->localities()->sync($need->localities()->pluck('localities.id'));
    runMatching();
    expect($found())->toBe([$another->id]);
});

test('changing a fulfilled need on an open lead makes it a new need', function () {
    $lead = buyer($this->priya);
    $copy = app(AddLeadToAnotherProject::class)->handle($lead, Project::factory()->create(), $this->priya);
    buy($lead->customer, $lead);
    expect($copy->requirement->fresh()->is_active)->toBeFalse();

    app(SaveRequirement::class)->handle($copy->customer, $copy->requirement->fresh(), ['bhk' => 2], $this->priya);
    expect($copy->requirement->fresh()->is_active)->toBeFalse();
    app(SaveRequirement::class)->handle($copy->customer, $copy->requirement->fresh(), ['bhk' => 3], $this->priya);
    expect($copy->requirement->fresh()->is_active)->toBeTrue();
});

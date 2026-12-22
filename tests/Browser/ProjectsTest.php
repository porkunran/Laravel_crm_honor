<?php

use App\Actions\Inventory\BlockUnit;
use App\Actions\Visits\ScheduleVisit;
use App\Enums\MatchStatus;
use App\Enums\Theme;
use App\Enums\UnitStatus;
use App\Models\Booking;
use App\Models\ChannelPartner;
use App\Models\CustomerRequirement;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectMatch;
use App\Models\SiteVisit;
use Carbon\CarbonImmutable;

const FITS = 'document.documentElement.scrollWidth <= window.innerWidth';

/** Two towers of units in every state, visits, a booking, a broker's claim and matches. @return array<string, int> */
function busyProject(): array
{
    [$manager, $priya] = managerWithExecutive();
    $partner = ChannelPartner::factory()->create(['name' => 'Ravi Realty and Property Consultants', 'firm' => 'Ravi Associates']);
    $project = projectWithUnits(...array_map(fn (int $i) => 'A'.(intdiv($i, 6) + 1).'0'.($i % 6 + 1), range(0, 23)));
    $project->units()->get()->each(fn ($unit) => $unit->update(['floor' => (int) $unit->number[1]]));
    $project->update(['commission_type' => 'percent', 'commission_value' => 2, 'address' => '12 Rajiv Gandhi Salai', 'possession_on' => '2027-06-30']);
    $units = $project->units()->orderBy('number')->get();
    $lead = fn (array $data = []) => Lead::factory()->ownedBy($priya)->create($data + ['project_id' => $project->id]);

    app(BlockUnit::class)->handle($units[3], $held = $lead(), $priya);
    $held->customer->update(['name' => 'Venkatasubramanian Krishnamoorthy']);
    $booking = book($lead(['channel_partner_id' => $partner->id]), ['unit_id' => $units[0]->id]);
    $booking->milestones()->orderByDesc('sort_order')->first()->update(['due_on' => today()->subDays(3)]);
    book($lead(), ['unit_id' => $units[1]->id]);
    foreach ([0, 0, 0, 0, 2] as $index => $days) {
        app(ScheduleVisit::class)->handle($lead(), CarbonImmutable::now()->addDays($days + 1)->setTime(10 + $index, 0), ['visitors' => 3], $priya);
    }
    $late = SiteVisit::query()->first();
    $late->update(['scheduled_at' => now()->subHours(2)]);

    foreach ([92, 71] as $score) {
        $old = Lead::factory()->ownedBy($priya)->lost()->create();
        $need = CustomerRequirement::query()->firstOrCreate(['customer_id' => $old->customer_id]);
        ProjectMatch::create(['requirement_id' => $need->id, 'customer_id' => $old->customer_id, 'project_id' => $project->id, 'unit_configuration_id' => $project->configurations()->value('id'), 'score' => $score, 'criteria' => ['location' => 'yes', 'budget' => 'partly', 'bhk' => 'yes', 'rate' => 'no'], 'status' => MatchStatus::New]);
    }

    return ['PROJECT' => $project->id, 'BOOKING' => $booking->id, 'LEAD' => $held->id, 'MANAGER' => $manager->id];
}

test('project, visit, booking and broker screens fit and run cleanly', function (string $path, int $width, string $theme) {
    $ids = busyProject();
    $admin = admin();
    $admin->update(['theme' => Theme::from($theme)]);
    $this->actingAs($admin);

    visit(strtr($path, array_map(strval(...), $ids)))->resize($width, 900)->assertNoSmoke()->assertDontSee('Something went wrong')
        ->assertScript(FITS, true)->assertScript('document.documentElement.classList.contains("dark")', $theme === 'dark')
        ->screenshot(filename: 'm3-'.trim(preg_replace('/[^a-z0-9]+/i', '-', $path), '-')."-{$width}-{$theme}");
})->with(['/projects', '/projects/new', '/projects/PROJECT', '/projects/PROJECT?tab=units', '/projects/PROJECT?tab=enquiries', '/projects/PROJECT?tab=matches', '/projects/PROJECT/setup?step=2', '/projects/PROJECT/setup?step=3', '/projects/PROJECT/setup?step=4', '/visits', '/visits?view=table', '/bookings', '/bookings/BOOKING', '/brokers', '/brokers?tab=commissions', '/leads/LEAD'])
    ->with([375, 1440])->with(['light', 'dark']);

test('on a phone an executive blocks a unit, then books it from the grid', function () {
    [, $priya] = managerWithExecutive();
    $project = projectWithUnits('A101', 'A102');
    $lead = Lead::factory()->ownedBy($priya)->create(['project_id' => $project->id]);
    $this->actingAs($priya);

    $page = visit("/projects/{$project->id}?tab=units")->resize(375, 800)->click('[aria-label^="A101"]')->assertSee('₹40,00,000')->screenshot(filename: 'unit-sheet-375')
        ->click('button:has-text("Block for a lead")')->click('#f-lead-id')->click("[role=option]:has-text(\"{$lead->customer->name}\")")->press('Block unit')->assertSee('is blocked for')
        ->assertVisible('[aria-label*="A101"][aria-label*="Blocked"]');
    expect($project->units()->firstWhere('number', 'A101')->status)->toBe(UnitStatus::Blocked);

    $page->click('[aria-label^="A101"]')->click('button:has-text("Record booking")')->assertValue('#f-agreement-value', '4000000')->fill('#f-booking-amount', '2 L')->screenshot(filename: 'unit-booking-375')
        ->press('Save booking')->assertVisible('[aria-label*="A101"][aria-label*="Booked"]')->assertNoSmoke()->assertScript(FITS, true);
    expect(Booking::sole()->unit_label)->toBe('A101')->and($lead->fresh()->stage->system_key)->toBe('stage.won');
});

test('an admin adds a project from details to review', function () {
    $this->actingAs(admin());

    $page = visit('/projects/new')->resize(1440, 900)->fill('#f-name', 'Skyline OMR')->click('#f-locality-id')->type('#f-locality-id', 'Perungudi')->click('[role=option]:has-text("Perungudi")')
        ->click('button:has-text("Next: Types")')->assertVisible('#f-saleable-min-sqft')
        ->click('label:has-text("2 BHK")')->fill('#f-saleable-min-sqft', '960')->fill('#f-saleable-max-sqft', '1033')->fill('#f-carpet-min-sqft', '760')->fill('#f-carpet-max-sqft', '818')->fill('#f-rate-per-saleable-sqft', '4500')->keys('#f-rate-per-saleable-sqft', 'Tab')
        ->assertSee('₹43.2 L – ₹46.5 L')->screenshot(filename: 'setup-type-1440')->press('Save unit type')->click('button:has-text("Next: Units")')
        ->fill('#f-towers', 'A, B')->fill('#f-floors', '6')->fill('#f-flats', '6')->keys('#f-flats', 'Tab')->assertSee('72 units: A101 to B606')->screenshot(filename: 'setup-generate-1440')->click('button:has-text("Generate units")')->assertSee('72 units so far')
        ->click('button:has-text("Next: Review")')->assertSee('72 in 2 towers')->click('button:has-text("Finish: open for leads")')->assertSee('72 of 72');
    $page->assertNoSmoke();

    expect(Project::sole()->is_draft)->toBeFalse();
});

test('a visit is dragged to another day', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 10:00'));
    [, $priya] = managerWithExecutive();
    $lead = Lead::factory()->ownedBy($priya)->create();
    $visit = app(ScheduleVisit::class)->handle($lead, CarbonImmutable::parse('2026-12-15 11:00'), [], $priya);
    $this->actingAs($priya);

    visit('/visits')->resize(1440, 1000)->drag("[draggable=true]:has-text(\"{$lead->customer->name}\")", '[aria-label="Plan a visit on December 17"], [aria-label="Plan a visit on 17 December"]')->assertSee('Visit moved to 17/12/2026')->assertNoSmoke();
    expect($visit->fresh()->scheduled_at->format('Y-m-d H:i'))->toBe('2026-12-17 11:00');
});

test('the broker is required on the lead form and asked for on the call log', function (int $width, string $theme) {
    [$manager, $priya] = managerWithExecutive();
    $manager->update(['theme' => Theme::from($theme)]);
    $project = projectWithUnits('A101');
    ChannelPartner::factory()->create(['name' => 'Ravi Realty and Property Consultants']);
    $lead = Lead::factory()->ownedBy($priya)->create(['project_id' => $project->id, 'source_id' => source('channel_partner')->id]);
    app(BlockUnit::class)->handle($project->units()->sole(), $lead, $priya);
    $this->actingAs($manager);
    $shot = "{$width}-{$theme}";

    visit('/leads/new')->resize($width, 900)->select('#f-source-id', 'Channel partner')->assertVisible('#f-channel-partner-id')->click('button:has-text("Save lead")')
        ->assertSee('Choose the broker who brought this customer')->assertScript(FITS, true)->assertNoSmoke()->screenshot(filename: "broker-form-{$shot}");
    visit("/projects/{$project->id}?tab=units")->resize($width, 900)->click('[aria-label^="A101"]')->click('button:has-text("Hold longer")')->assertSee('at the latest')->assertScript(FITS, true)->screenshot(filename: "broker-hold-{$shot}");
    visit("/leads/{$lead->id}")->resize($width, 900)->assertSee('Incomplete: broker')->screenshot(filename: "broker-lead-{$shot}")->click('button:has-text("Log")')
        ->click('label:has-text("RNR")')->click('#f-broker-id')->click('[role=option]:has-text("Ravi Realty")')->assertScript(FITS, true)->screenshot(filename: "broker-call-{$shot}")
        ->click('[role=dialog] button:has-text("Save"):visible')->assertSee('Call logged')->assertDontSee('Incomplete: broker')->assertNoSmoke();
    expect($lead->fresh()->channel_partner_id)->not->toBeNull();
})->with([375, 1440])->with(['light', 'dark']);

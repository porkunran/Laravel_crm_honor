<?php

use App\Domain\Reports\Period;
use App\Domain\Reports\ReportScope;
use App\Enums\CommissionStatus;
use App\Enums\IntegrationKind;
use App\Enums\Measure;
use App\Livewire\Marketing\Index;
use App\Models\Campaign;
use App\Models\CampaignSpend;
use App\Models\ChannelPartner;
use App\Models\Lead;
use App\Models\PartnerCommission;
use App\Models\Unit;
use App\Queries\MarketingReport;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

test('only admins see and enter what marketing costs', function (string $role) {
    $campaign = Campaign::create(['source_id' => source('99acres')->id, 'name' => 'Gold package']);
    $this->actingAs($role())->get('/reports/marketing')->assertForbidden();
    $this->get('/')->assertDontSee('/reports/marketing');
    Livewire::test(Index::class)->assertForbidden();
    expect(auth()->user()->can('update', $campaign))->toBeFalse()->and(auth()->user()->can('create', CampaignSpend::class))->toBeFalse();
})->with(['manager', 'executive']);

test('losing admin rights stops an open marketing screen', function () {
    $admin = admin();
    $screen = Livewire::actingAs($admin)->test(Index::class)->call('enterSpend');
    $admin->syncRoles(['executive']);
    $screen->call('save')->assertForbidden();
});

test('a campaign is added once per source, and keeps its source', function () {
    $screen = Livewire::actingAs(admin())->test(Index::class)->call('editCampaign')->call('save')->assertHasErrors(['source_id', 'name'])
        ->set('source_id', (string) source('99acres')->id)->set('name', 'Gold package')->set('starts_on', '2027-01-10')->set('ends_on', '2027-01-01')->call('save')->assertHasErrors('ends_on')
        ->set('ends_on', null)->call('save')->assertHasNoErrors()->assertSet('open', false);
    $campaign = Campaign::sole();

    $screen->call('editCampaign')->set('source_id', (string) source('99acres')->id)->set('name', 'Gold package')->call('save')->assertHasErrors('name')
        ->set('source_id', (string) source('magicbricks')->id)->call('save')->assertHasNoErrors();
    $screen->call('editCampaign', $campaign->id)->set('source_id', (string) source('facebook_ad')->id)->set('name', 'Gold 2027')->call('save');

    expect($campaign->fresh()->name)->toBe('Gold 2027')->and($campaign->fresh()->source->system_key)->toBe('99acres');
});

test('spend is entered per month, changed and taken away', function () {
    $this->travelTo('2027-03-20 10:00');
    $gold = Campaign::create(['source_id' => source('99acres')->id, 'name' => 'Gold package', 'starts_on' => '2027-01-01']);
    $ended = Campaign::create(['source_id' => source('99acres')->id, 'name' => 'Old package', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31']);
    $screen = Livewire::actingAs(admin())->test(Index::class)->assertSee('No spend entered last month for Gold package');

    $screen->call('enterSpend')->assertDontSee('Old package</label', false)->set('month', '2027-02')->set("amounts.{$gold->id}", 'lots')->call('save')->assertHasErrors("amounts.{$gold->id}")
        ->set("amounts.{$gold->id}", '25,000')->set("amounts.{$ended->id}", '999')->call('save')->assertHasNoErrors()->assertDontSee('No spend entered last month');
    expect(CampaignSpend::sole()->amount)->toBe(25_000)->and(CampaignSpend::sole()->month->toDateString())->toBe('2027-02-01');

    $screen->call('enterSpend')->set('month', '2027-02')->assertSet("amounts.{$gold->id}", '25000')->set("amounts.{$gold->id}", '')->call('save');
    expect(CampaignSpend::count())->toBe(0);
    $screen->call('enterSpend')->set('month', '2027-02')->set("amounts.{$gold->id}", '1.5 L')->call('save');
    expect(CampaignSpend::sole()->amount)->toBe(150_000);
    $screen->call('enterSpend')->set('month', '2019-02')->call('save')->assertHasErrors('month');
});

test('cost and return follow from spend, leads and bookings, with broker commission as spend', function () {
    $this->travelTo('2027-03-20 10:00');
    $project = projectWithUnits('A101', 'A102');
    $campaign = Campaign::create(['source_id' => source('facebook_ad')->id, 'name' => 'December offer']);
    $campaign->spend()->create(['month' => '2027-03-01', 'amount' => 60_000]);
    $campaign->spend()->create(['month' => '2027-01-01', 'amount' => 11_111]);
    $empty = Campaign::create(['source_id' => source('99acres')->id, 'name' => 'Gold package']);
    $empty->spend()->create(['month' => '2027-03-01', 'amount' => 40_000]);
    [$ad] = Lead::factory()->count(3)->create(['source_id' => source('facebook_ad')->id, 'campaign_id' => $campaign->id, 'project_id' => $project->id]);
    $value = book($ad, ['unit_id' => Unit::where('number', 'A101')->value('id')], admin())->agreement_value;
    $broker = Lead::factory()->create(['source_id' => source('channel_partner')->id, 'project_id' => $project->id]);
    $sale = book($broker, ['unit_id' => Unit::where('number', 'A102')->value('id')], admin());
    $partner = ChannelPartner::factory()->create();
    PartnerCommission::query()->delete();
    PartnerCommission::create(['booking_id' => $sale->id, 'channel_partner_id' => $partner->id, 'project_id' => $project->id, 'amount' => 90_000, 'status' => CommissionStatus::Pending]);

    $report = app(MarketingReport::class);
    $period = Period::month(CarbonImmutable::today());
    $sources = collect($report->sources(ReportScope::company(), $period))->keyBy('id');
    $facebook = $sources[source('facebook_ad')->id];

    expect($facebook['spend'])->toBe(60_000)->and($facebook['numbers']->get(Measure::Leads))->toBe(3)->and($facebook['numbers']->get(Measure::BookingValue))->toBe($value)
        ->and($sources[source('channel_partner')->id])->toMatchArray(['spend' => 90_000, 'commission' => 90_000])
        ->and(MarketingReport::findings($sources->values()->all()))->toBe(['best' => ['name' => $facebook['name'], 'cost' => 60_000], 'none' => [['name' => $sources[source('99acres')->id]['name'], 'spend' => 40_000]]]);

    $campaigns = collect($report->campaigns(ReportScope::company(), $period))->keyBy(fn (array $row) => $row['campaign']->name);
    expect($campaigns['December offer']['numbers']->get(Measure::Leads))->toBe(3)->and($campaigns['December offer']['numbers']->get(Measure::Bookings))->toBe(1)->and($campaigns['Gold package']['numbers'])->toBeNull();

    // ₹60,000 for 3 leads.
    Livewire::actingAs(admin())->test(Index::class)->set('period', 'this_month')->assertSee('20,000')->assertSee('broker commission')->assertSee("don't name the campaign", false);
    PartnerCommission::query()->update(['status' => CommissionStatus::Reversed]);
    expect(collect($report->sources(ReportScope::company(), $period))->keyBy('id')[source('channel_partner')->id]['spend'])->toBe(0);
});

test('leads of one Facebook campaign share a campaign record', function () {
    connected(IntegrationKind::Meta);
    metaAnswers();
    leadgen()->assertOk();
    $campaign = Campaign::sole();

    expect($campaign->name)->toBe('December offer')->and(Lead::sole()->campaign_id)->toBe($campaign->id);
    $this->travel(2)->days();
    Campaign::withTrashed()->createOrFirst(['source_id' => $campaign->source_id, 'name' => 'December offer']);
    expect(Campaign::count())->toBe(1);
});

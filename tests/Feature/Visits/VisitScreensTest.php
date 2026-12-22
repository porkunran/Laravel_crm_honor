<?php

use App\Actions\Visits\ScheduleVisit;
use App\Domain\Support\MasterData;
use App\Enums\VisitStatus;
use App\Livewire\Dashboard\Home;
use App\Livewire\Visits\FeedbackSheet;
use App\Livewire\Visits\Index;
use App\Livewire\Visits\VisitSheet;
use App\Models\Lead;
use App\Models\SiteVisit;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 11:00'));
    [$this->manager, $this->priya] = managerWithExecutive();
    $this->project = projectWithUnits('A101');
    $this->lead = Lead::factory()->ownedBy($this->priya)->create(['project_id' => $this->project->id]);
    $this->planned = fn (string $at = '2026-12-21 12:00') => app(ScheduleVisit::class)->handle($this->lead, CarbonImmutable::parse($at), [], $this->priya);
    $this->sheet = fn ($person = null) => Livewire::actingAs($person ?? $this->priya)->test(VisitSheet::class)->dispatch('open-visit', lead: $this->lead->id);
});

test('a visit is planned, confirmed, sent on WhatsApp, moved and cancelled from its sheet', function () {
    $sheet = ($this->sheet)()->assertSet('mode', 'plan')->call('save')->assertHasErrors('next_date')
        ->set(['next_date' => '2026-12-24', 'visitors' => '3', 'pickup' => 'cab'])->call('save')->assertHasErrors('pickup_address')
        ->set('pickup_address', 'Adyar depot')->call('save')->assertHasNoErrors()->assertDispatched('lead-updated');
    $visit = SiteVisit::sole();
    expect($visit->only('visitors', 'pickup_address'))->toBe(['visitors' => 3, 'pickup_address' => 'Adyar depot'])->and($visit->scheduled_at->format('Y-m-d H:i'))->toBe('2026-12-24 11:00');

    $sheet->dispatch('open-visit', lead: $this->lead->id)->assertSet('mode', 'view')->call('confirm')->call('whatsApp')->assertDispatched('open-link', fn ($name, $params) => str_contains($params['url'], 'wa.me') && str_contains(rawurldecode($params['url']), '24/12/2026'));
    expect($visit->fresh()->confirmed_at)->not->toBeNull();

    $sheet->call('switchTo', 'move')->assertSet('next_date', '2026-12-24')->set(['next_date' => '2026-12-26', 'next_time' => '16:00'])->call('save')->assertHasNoErrors();
    expect($visit->fresh()->scheduled_at->format('Y-m-d H:i'))->toBe('2026-12-26 16:00');

    $sheet->dispatch('open-visit', lead: $this->lead->id)->call('switchTo', 'cancel')->call('save')->assertHasErrors('reason')->set('reason', 'Family function')->call('save')->assertHasNoErrors();
    expect($visit->fresh()->status)->toBe(VisitStatus::Cancelled)->and($this->lead->nextFollowUp()->exists())->toBeTrue();
});

test('arrival can carry a location; feedback is required to finish', function () {
    $visit = ($this->planned)();
    ($this->sheet)()->call('checkIn', 12.94, 80.23)->call('feedback')->assertDispatched('open-visit-feedback', visit: $visit->id);
    expect((float) $visit->fresh()->check_in_latitude)->toBe(12.94);

    Livewire::test(FeedbackSheet::class)->dispatch('open-visit-feedback', visit: $visit->id)->call('save')->assertHasErrors(['interest', 'next_step'])
        ->set('unit_pick', $this->project->units()->value('id'))->assertCount('unit_ids', 1)
        ->set(['interest' => 'hot', 'objection_ids' => [(string) app(MasterData::class)->choices('objection')->first()->id], 'needs_loan' => 'yes', 'loan_amount' => '30 L', 'next_step' => 'negotiation'])
        ->call('save')->assertHasErrors('next_date')->set(['next_date' => '2026-12-22', 'next_time' => '10:00'])->call('save')->assertHasNoErrors()->assertDispatched('lead-updated');

    $feedback = $visit->fresh()->feedback;
    expect($visit->fresh()->status)->toBe(VisitStatus::Done)->and($feedback->loan_amount)->toBe(3_000_000)->and($feedback->units)->toHaveCount(1)->and($feedback->objections)->toHaveCount(1)
        ->and($this->lead->fresh()->stage->system_key)->toBe('stage.negotiation');
});

test('feedback can close the lead with a reason', function () {
    $visit = ($this->planned)();
    Livewire::actingAs($this->priya)->test(FeedbackSheet::class)->dispatch('open-visit-feedback', visit: $visit->id)->set(['interest' => 'cold', 'next_step' => 'lost'])->call('save')->assertHasErrors('reason_id')
        ->set('reason_id', (string) option('lost_reason.budget_mismatch')->id)->call('save')->assertHasNoErrors();
    expect($this->lead->fresh()->isOpen())->toBeFalse();
});

test('a no-show asks for a new date at once', function () {
    $visit = ($this->planned)();
    ($this->sheet)()->call('noShow')->assertDispatched('snackbar', type: 'warning');
    $this->travelTo(CarbonImmutable::parse('2026-12-21 14:00'));

    ($this->sheet)()->call('noShow')->assertSet('mode', 'plan')->assertSee('Marked as a no-show')->set(['next_date' => '2026-12-23'])->call('save')->assertHasNoErrors();
    expect($visit->fresh()->status)->toBe(VisitStatus::NoShow)->and($this->lead->nextVisit()->first()->scheduled_at->format('d'))->toBe('23');
});

test('others cannot open or work a visit', function () {
    $visit = ($this->planned)();
    ($this->sheet)(executive())->assertForbidden();
    Livewire::actingAs(executive())->test(FeedbackSheet::class)->dispatch('open-visit-feedback', visit: $visit->id)->assertForbidden();
    Livewire::actingAs(executive())->test(Index::class)->assertDontSee($this->lead->customer->name)->call('moveTo', $visit->id, '2026-12-28')->assertForbidden();

    $sheet = ($this->sheet)();
    $this->lead->update(['owner_id' => $this->manager->id]);
    foreach (['confirm', 'checkIn', 'noShow', 'feedback', 'whatsApp'] as $method) {
        (clone $sheet)->call($method)->assertForbidden();
    }
});

test('the calendar plans from a day, moves by dragging and keeps the time', function () {
    $visit = ($this->planned)();
    $page = Livewire::actingAs($this->priya)->test(Index::class)->assertSee($this->lead->customer->name)->assertViewHas('summary', fn (array $summary) => $summary['upcoming'] === 1);
    $page->call('moveTo', $visit->id, '2026-12-28')->assertDispatched('snackbar', type: 'success')->call('moveTo', $visit->id, '2026-12-20')->assertDispatched('snackbar', type: 'warning');
    expect($visit->fresh()->scheduled_at->format('Y-m-d H:i'))->toBe('2026-12-28 12:00');
    $page->call('shift', 1)->assertSee('January 2027')->call('today')->assertSee('December 2026')->set('view', 'table')->assertSee('28/12/2026');

    $new = Lead::factory()->ownedBy($this->priya)->create();
    Livewire::test(VisitSheet::class)->dispatch('plan-visit', date: '2026-12-30')->assertSet('mode', 'pick')->call('save')->assertHasErrors('picked')
        ->set('picked', $new->id)->assertSet('mode', 'plan')->assertSet('next_date', '2026-12-30')->call('save')->assertHasNoErrors();
    expect($new->nextVisit()->exists())->toBeTrue();
    Livewire::test(VisitSheet::class)->dispatch('plan-visit')->set('picked', Lead::factory()->ownedBy(executive())->create()->id)->assertForbidden();
});

test('visits whose time has passed are raised on the page and on Home', function () {
    ($this->planned)();
    $this->travelTo(CarbonImmutable::parse('2026-12-21 14:00'));
    Livewire::actingAs($this->priya)->test(Index::class)->assertSee('What happened?');
    Livewire::test(Home::class)->assertSee('Visits waiting for feedback');
});

test('managers export their team\'s month as CSV, which is logged; executives cannot', function () {
    ($this->planned)();
    $this->lead->customer->update(['name' => '=SUM(A1)']);
    $csv = $this->actingAs($this->manager)->get(route('visits.export', ['month' => '2026-12']))->assertOk()->streamedContent();
    expect($csv)->toContain('21/12/2026')->toContain("'=SUM(A1)")->toContain($this->project->name);
    $this->assertDatabaseHas('activity_log', ['log_name' => 'visits', 'event' => 'exported', 'causer_id' => $this->manager->id]);

    expect($this->actingAs(manager())->get(route('visits.export', ['month' => '2026-12']))->streamedContent())->not->toContain('21/12/2026');
    $this->actingAs($this->priya)->get(route('visits.export'))->assertForbidden();
});

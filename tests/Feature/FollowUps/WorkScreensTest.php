<?php

use App\Enums\AlertKind;
use App\Enums\FollowUpStatus;
use App\Livewire\Dashboard\Home;
use App\Livewire\FollowUps\FollowUpSheet;
use App\Livewire\FollowUps\Index;
use App\Livewire\Notifications\Bell;
use App\Livewire\Notifications\Index as Notifications;
use App\Livewire\Projects\Index as Projects;
use App\Models\Lead;
use App\Models\Locality;
use App\Models\Project;
use App\Notifications\LeadAlert;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 11:00'));
    [$this->manager, $this->priya] = managerWithExecutive();
    $this->lead = Lead::factory()->ownedBy($this->priya)->create();
    $this->alert = fn (string $title, AlertKind $kind = AlertKind::NewLead) => new LeadAlert($kind, $title, 'Body', "/leads/{$this->lead->id}");
});

test('the day view splits overdue, due and done', function () {
    $late = Lead::factory()->ownedBy($this->priya)->create();
    $late->nextFollowUp->update(['due_at' => now()->subDay()]);
    $done = Lead::factory()->ownedBy($this->priya)->create();
    $done->nextFollowUp->update(['status' => FollowUpStatus::Done, 'closed_at' => now()->subHour()]);
    $only = fn (Lead $lead) => fn ($items) => $items->pluck('lead_id')->all() === [$lead->id];

    Livewire::actingAs($this->priya)->test(Index::class)
        ->assertViewHas('overdue', $only($late))->assertViewHas('due', $only($this->lead))->assertViewHas('done', $only($done))
        ->assertViewHas('counts', fn (array $counts) => $counts['2026-12-21'] === 1);
});

test('week and month views count each day and open the day that is picked', function () {
    Livewire::actingAs($this->priya)->test(Index::class)->set('view', 'week')->assertViewHas('due', fn ($items) => $items->count() === 1)
        ->set('view', 'month')->assertSee('December 2026')->assertViewHas('days', fn ($days) => $days->count() === 35)
        ->call('shift', 1)->assertSee('January 2027')->call('pick', '2026-12-25')->assertSet('view', 'list')->assertSee('25/12/2026')
        ->set('date', 'rubbish')->assertSee('Today');
});

test('executives see their own follow-ups; managers see and narrow their team\'s', function () {
    Livewire::actingAs(executive())->test(Index::class)->assertDontSee($this->lead->customer->name);
    Livewire::actingAs($this->manager)->test(Index::class)->assertSee($this->lead->customer->name)->set('person', (string) $this->manager->id)->assertViewHas('due', fn ($items) => $items->isEmpty());
});

test('done asks for the next step; move keeps the follow-up', function () {
    $sheet = Livewire::actingAs($this->priya)->test(FollowUpSheet::class)->dispatch('open-follow-up-done', lead: $this->lead->id)->call('save')->assertHasErrors('next_choice');
    $sheet->set(['next_choice' => 'tomorrow', 'next_type' => 'whatsapp'])->call('save')->assertHasNoErrors()->assertDispatched('lead-updated');
    expect($this->lead->nextFollowUp()->first()->title)->toBe('Send a WhatsApp message');

    $sheet->dispatch('open-follow-up-move', lead: $this->lead->id)->set(['next_choice' => 'pick', 'next_date' => '2026-12-28', 'next_time' => '16:00'])->call('save')->assertHasNoErrors();
    expect($this->lead->nextFollowUp()->first()->only('move_count', 'title'))->toBe(['move_count' => 1, 'title' => 'Send a WhatsApp message']);

    $sheet->dispatch('open-follow-up-done', lead: $this->lead->id)->call('closeInstead')->assertDispatched('open-stage', lead: $this->lead->id, close: true);
});

test('others cannot open or save the follow-up sheet', function () {
    Livewire::actingAs(executive())->test(FollowUpSheet::class)->dispatch('open-follow-up-done', lead: $this->lead->id)->assertForbidden();

    $sheet = Livewire::actingAs($this->priya)->test(FollowUpSheet::class)->dispatch('open-follow-up-move', lead: $this->lead->id);
    $this->lead->update(['owner_id' => $this->manager->id]);
    $this->lead->nextFollowUp()->first()->update(['assigned_to' => $this->manager->id]);
    $sheet->call('save')->assertForbidden();
});

test('home shows what needs attention and today\'s work', function () {
    $new = enquire();
    $new->update(['first_response_due_at' => now()->subMinute()]);

    Livewire::actingAs($this->priya)->test(Home::class)->assertSee('New leads not contacted in time')->assertSee($this->lead->customer->name)->assertDontSee('Leads with no owner');
});

test('alerts wait for the next sign-in, count on the bell and are read one by one or together', function () {
    $this->priya->notify(($this->alert)('First alert'));
    $this->priya->notify(($this->alert)('Second alert', AlertKind::Overdue));

    $this->actingAs($this->priya);
    event(new Login('web', $this->priya, false));
    Livewire::test(Home::class)->assertSee('2 alerts are waiting for you');
    Livewire::test(Home::class)->assertDontSee('waiting for you');

    $bell = Livewire::test(Bell::class)->assertSet('unread', 2);
    $this->priya->notify(($this->alert)('Third alert'));
    $bell->call('refresh')->assertSet('unread', 3)->assertDispatched('snackbar');

    $page = Livewire::test(Notifications::class)->assertSee('First alert')->call('choose', 'follow_ups')->assertSee('Second alert')->assertDontSee('First alert');
    $page->call('open', $this->priya->notifications()->where('data->title', 'Second alert')->value('id'))->assertRedirect("/leads/{$this->lead->id}");
    expect($this->priya->unreadNotifications()->count())->toBe(2);
    Livewire::test(Notifications::class)->call('markAllRead')->assertSee('You are up to date');
    expect($this->priya->unreadNotifications()->count())->toBe(0);
});

test('nobody can open another person\'s alert', function () {
    $this->priya->notify(($this->alert)('Private'));

    $id = $this->priya->notifications()->value('id');
    Livewire::actingAs($this->manager)->test(Notifications::class)->set('filter', 'all')->assertDontSee('Private');
    Livewire::actingAs($this->manager)->test(Notifications::class)->call('open', $id)->assertNotFound();
    expect($this->priya->unreadNotifications()->count())->toBe(1);
});

test('alerts also go by email, except the short reminder', function () {
    expect(($this->alert)('A')->via($this->priya))->toBe(['database', 'mail'])->and(($this->alert)('A', AlertKind::DueSoon)->via($this->priya))->toBe(['database'])
        ->and((string) ($this->alert)('New lead: Prem')->toMail($this->priya)->render())->toContain('New lead: Prem')->toContain(url("/leads/{$this->lead->id}"));
});

test('admins add and edit projects; others only read them', function () {
    $data = ['name' => 'Skyline OMR', 'locality_id' => Locality::firstWhere('name', 'Perungudi')->id, 'team_ids' => [(string) $this->priya->id]];
    $page = Livewire::actingAs(admin())->test(Projects::class)->call('create')->call('save')->assertHasErrors(['name', 'locality_id']);
    $page->set($data)->call('save')->assertHasNoErrors()->assertSee('Skyline OMR')->assertSee("New leads go to {$this->priya->name}");

    $project = Project::firstWhere('name', 'Skyline OMR');
    $page->call('edit', $project->id)->set('status', 'sold_out')->call('save')->assertHasErrors('status')->set('status', 'pre_launch')->call('save')->assertHasNoErrors();
    expect($project->fresh()->status->value)->toBe('pre_launch')->and($project->team->modelKeys())->toBe([$this->priya->id]);

    foreach ([$this->priya, $this->manager] as $person) {
        Livewire::actingAs($person)->test(Projects::class)->assertSee('Skyline OMR')->assertDontSee('Add project')->call('create')->assertForbidden();
        Livewire::actingAs($person)->test(Projects::class)->call('edit', $project->id)->assertForbidden();
        Livewire::actingAs($person)->test(Projects::class)->call('save')->assertForbidden();
    }
});

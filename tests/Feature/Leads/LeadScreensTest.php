<?php

use App\Enums\FollowUpType;
use App\Enums\SystemStage;
use App\Livewire\Customers\EditSheet;
use App\Livewire\Customers\Show as CustomerShow;
use App\Livewire\Leads\Create;
use App\Livewire\Leads\ExtrasSheet;
use App\Livewire\Leads\Index;
use App\Livewire\Leads\LogCallSheet;
use App\Livewire\Leads\MessageSheet;
use App\Livewire\Leads\RequirementSheet;
use App\Livewire\Leads\Show;
use App\Livewire\Leads\StageSheet;
use App\Livewire\Leads\Timeline;
use App\Livewire\Pipeline\Board;
use App\Livewire\Search\GlobalSearch;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Locality;
use App\Models\Project;
use App\Models\SavedFilter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 11:00'));
    [$this->manager, $this->priya] = managerWithExecutive();
    $this->colleague = executive();
    $this->lead = Lead::factory()->ownedBy($this->priya)->create(['customer_id' => Customer::factory()->create(['name' => 'Anitha R', 'primary_phone' => '+919840055555'])->id]);
});

test('add lead lists what is missing in plain words', function () {
    Livewire::actingAs($this->priya)->test(Create::class)->set('next_choice', '')->call('save')
        ->assertHasErrors(['name', 'mobile', 'source_id', 'project_id', 'budget_min', 'next_choice'])
        ->assertSee('Enter a 10-digit mobile number')->assertSee('Enter a minimum or maximum budget')->assertSee('6 things to fix before saving');
});

test('add lead saves with a maximum budget only and opens the lead', function () {
    Livewire::actingAs($this->priya)->test(Create::class)
        ->set(['mobile' => '98400 12345', 'name' => 'Prem', 'source_id' => (string) source()->id, 'project_id' => 'any', 'budget_max' => '45', 'bhk' => '2'])
        ->assertSee('Saved as ₹45,00,000')
        ->set('locality_pick', Locality::firstWhere('name', 'Perungudi')->id)->assertSet('locality_pick', null)
        ->call('save')->assertHasNoErrors()->assertRedirect();

    $lead = Lead::latest('id')->first();
    expect($lead->requirement->only('budget_min', 'budget_max', 'bhk'))->toBe(['budget_min' => null, 'budget_max' => 4_500_000, 'bhk' => 2])
        ->and($lead->requirement->localities->pluck('name')->all())->toBe(['Perungudi'])->and($lead->project_id)->toBeNull();
});

test('budget limits and order are checked', function (string $minimum, string $maximum, string $message) {
    Livewire::actingAs($this->priya)->test(Create::class)->set('budget_min', $minimum)->set('budget_max', $maximum)->assertSee($message);
})->with([['50 L', '45 L', 'Maximum must be more than minimum'], ['', '2 L', 'Enter an amount from ₹5 L to ₹50 Cr'], ['lots', '', 'Enter an amount from']]);

test('a picked follow-up time must be ahead', function () {
    Livewire::actingAs($this->priya)->test(Create::class)->set(['next_choice' => 'pick', 'next_date' => '2026-12-21', 'next_time' => '09:00'])->call('save')->assertSee('Pick a time from now on');
});

test('a known mobile warns while typing; a colleague sees only the name and owner', function () {
    Livewire::actingAs($this->priya)->test(Create::class)->set('mobile', '9840055555')
        ->assertSee('Existing customer: Anitha R')->assertSee('Open history')->assertSet('name', 'Anitha R')->assertSet('email', $this->lead->customer->email)
        ->set('project_id', (string) $this->lead->project_id)->assertSee('already have an open lead');

    Livewire::actingAs($this->colleague)->test(Create::class)->set('mobile', '9840055555')
        ->assertSee("Looked after by {$this->priya->name}")->assertDontSee('Open history')->assertSet('email', '')->assertDontSee($this->lead->customer->email);

    Livewire::actingAs($this->colleague)->test(Create::class, ['customer' => $this->lead->customer_id])->assertForbidden();
});

test('an enquiry for a colleague\'s customer goes to the colleague and returns to the list', function () {
    Livewire::actingAs($this->colleague)->test(Create::class)
        ->set(['mobile' => '9840055555', 'source_id' => (string) source()->id, 'project_id' => 'any', 'budget_min' => '40 L'])->call('save')->assertRedirect(route('leads.index'));

    expect(Lead::latest('id')->first()->owner_id)->toBe($this->priya->id);
});

test('the lead screen shows the work to its owner and nothing to others', function () {
    Livewire::actingAs($this->priya)->test(Show::class, ['lead' => $this->lead])->assertSee('Anitha R')->assertSee('Next action')->assertSee('+91 98400 55555')
        ->call('togglePriority')->assertSee('High priority')
        ->set('tab', 'details')->assertSee('First contacted')->set('tab', 'requirement')->assertSee('Preferred locations');
    Livewire::actingAs($this->colleague)->test(Show::class, ['lead' => $this->lead])->assertForbidden();
    $this->actingAs($this->colleague)->get(route('leads.show', $this->lead))->assertForbidden();
});

test('someone with another lead of the customer reads but cannot act', function () {
    Lead::factory()->ownedBy($this->colleague)->create(['customer_id' => $this->lead->customer_id]);

    Livewire::actingAs($this->colleague)->test(Show::class, ['lead' => $this->lead])->assertSee('You can read this history')->assertDontSee('WhatsApp')
        ->call('togglePriority')->assertForbidden();
});

test('every sheet refuses someone who does not work the lead', function (string $sheet, string $event, array $data) {
    Livewire::actingAs($this->colleague)->test($sheet)->dispatch($event, ...(['lead' => $this->lead->id] + $data))->assertForbidden();
})->with([
    [LogCallSheet::class, 'open-log-call', []], [StageSheet::class, 'open-stage', []], [MessageSheet::class, 'open-message', ['channel' => 'email']],
    [ExtrasSheet::class, 'open-extras', ['mode' => 'note']], [RequirementSheet::class, 'open-requirement', []],
]);

test('access is checked again on save, not only on opening', function (string $sheet, string $event, array $data) {
    $screen = Livewire::actingAs($this->priya)->test($sheet)->dispatch($event, ...(['lead' => $this->lead->id] + $data));
    $this->lead->update(['owner_id' => $this->colleague->id]);

    $screen->call('save')->assertForbidden();
})->with([
    [LogCallSheet::class, 'open-log-call', []], [StageSheet::class, 'open-stage', []], [MessageSheet::class, 'open-message', ['channel' => 'whatsapp']],
    [ExtrasSheet::class, 'open-extras', ['mode' => 'note']], [RequirementSheet::class, 'open-requirement', []],
]);

test('log call: outcome, then next step', function () {
    $sheet = Livewire::actingAs($this->priya)->test(LogCallSheet::class)->dispatch('open-log-call', lead: $this->lead->id)->assertSee('Log call with Anitha R');
    $sheet->call('save')->assertHasErrors('outcome');
    $sheet->set('outcome', option('call_outcome.connected')->id)->call('save')->assertHasErrors('next_choice');
    $sheet->set(['next_choice' => 'tomorrow', 'next_title' => 'Share price sheet', 'note' => 'Good talk'])->call('save')->assertHasNoErrors()->assertSet('open', false)->assertDispatched('lead-updated');

    $next = $this->lead->nextFollowUp()->first();
    expect($next->title)->toBe('Share price sheet')->and($next->due_at->format('d H:i'))->toBe('22 10:00');

    $sheet->dispatch('open-log-call', lead: $this->lead->id)->set('outcome', option('call_outcome.rnr')->id)->assertSee('sets the next try by itself')->call('save')->assertHasNoErrors();
    $sheet->dispatch('open-log-call', lead: $this->lead->id)->set('outcome', option('call_outcome.visit_fixed')->id)->call('save')->assertHasErrors('next_date')
        ->set(['next_date' => '2026-12-26', 'next_time' => '11:30'])->call('save')->assertHasNoErrors();
    expect($this->lead->nextFollowUp()->first()->type)->toBe(FollowUpType::Visit);

    $sheet->dispatch('open-log-call', lead: $this->lead->id)->set('outcome', option('call_outcome.callback')->id)->assertSee('Keep: Visit')->set('next_choice', 'keep')->call('save')->assertHasNoErrors();
    $sheet->dispatch('open-log-call', lead: $this->lead->id)->set('outcome', option('call_outcome.not_interested')->id)->assertSet('reason_id', option('lost_reason.not_interested')->id)->call('save')->assertHasNoErrors();
    expect($this->lead->fresh()->isOpen())->toBeFalse();
});

test('the stage sheet asks each target for what it needs', function () {
    $sheet = Livewire::actingAs($this->priya)->test(StageSheet::class)->dispatch('open-stage', lead: $this->lead->id);
    $sheet->set('stage', option('stage.visit_scheduled')->id)->call('save')->assertHasErrors('next_date')
        ->set('next_date', '2026-12-24')->call('save')->assertHasNoErrors();

    $sheet->dispatch('open-stage', lead: $this->lead->id, close: true)->call('save')->assertHasErrors('reason_id');
    $sheet->set('stage', option('stage.won')->id)->call('save')->assertHasErrors(['unit_label', 'agreement_value', 'booking_amount'])
        ->set(['unit_label' => 'B504', 'agreement_value' => '46.2 L', 'booking_amount' => '2 L'])->call('save')->assertHasNoErrors();

    expect($this->lead->fresh()->stage->system_meaning)->toBe(SystemStage::Won)->and($this->lead->booking->agreement_value)->toBe(4_620_000)->and($this->lead->booking->booking_amount)->toBe(200_000);
});

test('messages open ready to send', function () {
    Mail::fake();
    Livewire::actingAs($this->priya)->test(MessageSheet::class)->dispatch('open-message', lead: $this->lead->id, channel: 'whatsapp')
        ->assertSet('message', fn (string $text) => str_contains($text, 'Hello Anitha R') && str_contains($text, $this->priya->name))
        ->call('save')->assertDispatched('open-link', fn (string $event, array $data) => str_starts_with($data['url'], 'https://wa.me/919840055555?text='))
        ->dispatch('open-message', lead: $this->lead->id, channel: 'email')->set('message', '')->call('save')->assertHasErrors('message')
        ->set('message', 'Hi')->call('save')->assertHasNoErrors();
    Mail::assertQueuedCount(1);
});

test('extras: a note, another project, and a new owner for managers only', function () {
    $project = Project::factory()->create();
    $sheet = Livewire::actingAs($this->priya)->test(ExtrasSheet::class);
    $sheet->dispatch('open-extras', lead: $this->lead->id, mode: 'note')->call('save')->assertHasErrors('note')->set('note', 'Call after 6')->call('save')->assertHasNoErrors();
    $sheet->dispatch('open-extras', lead: $this->lead->id, mode: 'project')->set('project_id', $this->lead->project_id)->call('save')->assertHasErrors('project_id')
        ->set('project_id', $project->id)->call('save')->assertRedirect();
    expect(Lead::where('project_id', $project->id)->exists())->toBeTrue();
    Livewire::actingAs($this->priya)->test(ExtrasSheet::class)->dispatch('open-extras', lead: $this->lead->id, mode: 'owner')->assertForbidden();

    Livewire::actingAs($this->manager)->test(ExtrasSheet::class)->dispatch('open-extras', lead: $this->lead->id, mode: 'owner')
        ->set('owner_id', $this->colleague->id)->call('save')->assertHasErrors('owner_id')
        ->set('owner_id', $this->manager->id)->call('save')->assertHasNoErrors();
    expect($this->lead->fresh()->owner_id)->toBe($this->manager->id);
});

test('the requirement is edited with typed amounts and shown back the same way', function () {
    $sheet = Livewire::actingAs($this->priya)->test(RequirementSheet::class)->dispatch('open-requirement', lead: $this->lead->id)->assertSet('budget_max', '45 L');
    $sheet->set(['budget_max' => '1.25 Cr', 'area_min_sqft' => '1200', 'area_max_sqft' => '1000'])->call('save')->assertHasErrors('area_max_sqft')
        ->set(['area_max_sqft' => '1400', 'rate_max' => '6500', 'timeline_id' => (string) option('timeline.immediate')->id])->call('save')->assertHasNoErrors()
        ->dispatch('open-requirement', lead: $this->lead->id)->assertSet('budget_max', '1.25 Cr')->assertSet('rate_max', '6500');

    expect($this->lead->requirement->fresh()->budget_max)->toBe(12_500_000);
});

test('the timeline shows this lead or all history, narrows by kind and is private', function () {
    $older = Lead::factory()->ownedBy($this->priya)->lost()->create(['customer_id' => $this->lead->customer_id]);
    $older->activities()->create(['customer_id' => $older->customer_id, 'type' => 'note', 'title' => 'Note', 'body' => 'From long ago', 'occurred_at' => now()->subMonths(4)]);
    $this->lead->activities()->create(['customer_id' => $older->customer_id, 'type' => 'call', 'title' => 'Call', 'body' => 'From today', 'occurred_at' => now()]);

    $data = ['customerId' => $this->lead->customer_id, 'leadId' => $this->lead->id];
    Livewire::actingAs($this->priya)->test(Timeline::class, $data)->assertSee('From today')->assertDontSee('From long ago')
        ->set('everything', true)->assertSee('From long ago')->assertSee($older->code)
        ->set('filter', 'calls')->assertDontSee('From long ago')->assertSee('From today');
    Livewire::actingAs($this->colleague)->test(Timeline::class, $data)->assertForbidden();
});

test('the list searches, filters, counts and saves filters', function () {
    $lost = Lead::factory()->ownedBy($this->priya)->lost()->create();
    $new = Lead::factory()->ownedBy($this->priya)->stage('new')->create(['is_high_priority' => true]);
    Lead::factory()->ownedBy($this->colleague)->create(['customer_id' => Customer::factory()->create(['name' => 'Hidden Person'])->id]);

    $list = Livewire::actingAs($this->priya)->test(Index::class)->assertDontSee('Hidden Person')->assertViewHas('counts', fn (array $counts) => $counts['all'] === 2 && $counts['new'] === 1 && $counts['closed'] === 1);
    $ids = fn (array $expected) => fn ($leads) => $leads->pluck('id')->sort()->values()->all() === $expected;

    $list->set('search', '98400 555')->assertViewHas('leads', $ids([$this->lead->id]))
        ->set('search', 'anitha')->assertViewHas('leads', $ids([$this->lead->id]))
        ->set('search', $new->code)->assertViewHas('leads', $ids([$new->id]))->set('search', '')
        ->call('choose', 'closed')->assertViewHas('leads', $ids([$lost->id]))
        ->call('choose', 'all')->set('priority', 'high')->assertViewHas('leads', $ids([$new->id]))
        ->call('saveFilter')->assertHasErrors('filterName')->set('filterName', 'Hot')->call('saveFilter')->assertHasNoErrors()
        ->call('clearFilters')->assertViewHas('leads', $ids([$this->lead->id, $new->id]));

    $filter = SavedFilter::sole();
    $list->call('applyFilter', $filter->id)->assertSet('priority', 'high');
    Livewire::actingAs($this->colleague)->test(Index::class)->call('applyFilter', $filter->id)->assertForbidden();
    Livewire::actingAs($this->colleague)->test(Index::class)->call('deleteFilter', $filter->id)->assertForbidden();
    $this->actingAs($this->priya);
    $list->call('deleteFilter', $filter->id);
    expect(SavedFilter::count())->toBe(0);
});

test('every chip runs', function (string $chip) {
    Livewire::actingAs($this->manager)->test(Index::class)->call('choose', $chip)->assertOk();
})->with(['new', 'overdue', 'telecalling', 'sales', 'late', 'stale', 'unassigned', 'closed', 'nonsense']);

test('the board moves a card, and asks first for a visit, a win or a loss', function () {
    $board = Livewire::actingAs($this->priya)->test(Board::class)->assertSee('Anitha R');
    $board->call('drop', $this->lead->id, 0, (string) option('stage.qualified')->id)->assertNotDispatched('open-stage');
    expect($this->lead->fresh()->stage->system_key)->toBe('stage.qualified');

    foreach (['visit_scheduled', 'won', 'lost', 'disqualified'] as $stage) {
        $board->call('drop', $this->lead->id, 0, (string) option("stage.{$stage}")->id)->assertDispatched('open-stage', lead: $this->lead->id, stage: option("stage.{$stage}")->id);
    }
    expect($this->lead->fresh()->stage->system_key)->toBe('stage.qualified');

    Livewire::actingAs($this->colleague)->test(Board::class)->assertDontSee('Anitha R')->call('drop', $this->lead->id, 0, (string) option('stage.new')->id)->assertForbidden();
});

test('the customer page shows every lead, edits details and stops contact', function () {
    Lead::factory()->ownedBy($this->colleague)->create(['customer_id' => $this->lead->customer_id]);
    $customer = $this->lead->customer;
    $page = Livewire::actingAs($this->priya)->test(CustomerShow::class, ['customer' => $customer])->assertSee('Leads · 2');

    Livewire::actingAs($this->priya)->test(EditSheet::class)->dispatch('open-customer-edit', customer: $customer->id)
        ->set('mobile', '123')->assertHasErrors('mobile')->set(['mobile' => '98400 77777', 'name' => 'Anitha Rajan'])->call('save')->assertHasNoErrors();
    expect($customer->fresh()->only('name', 'primary_phone'))->toBe(['name' => 'Anitha Rajan', 'primary_phone' => '+919840077777']);

    $taken = Customer::factory()->create(['primary_phone' => '+919840088888']);
    Livewire::actingAs($this->priya)->test(EditSheet::class)->dispatch('open-customer-edit', customer: $customer->id)->set('mobile', '9840088888')->assertSee('already has this mobile number');

    $stranger = executive();
    Livewire::actingAs($stranger)->test(EditSheet::class)->dispatch('open-customer-edit', customer: $customer->id)->assertForbidden();
    Livewire::actingAs($stranger)->test(CustomerShow::class, ['customer' => $customer])->assertForbidden();

    $this->actingAs($this->priya);
    $page->call('setDoNotContact', true)->assertSee('Do not contact, since');
    expect($customer->leads()->open()->count())->toBe(0);
});

test('a closed-lead colleague can read the customer but not opt them out', function () {
    Lead::factory()->ownedBy($this->colleague)->lost()->create(['customer_id' => $this->lead->customer_id]);

    Livewire::actingAs($this->colleague)->test(CustomerShow::class, ['customer' => $this->lead->customer])->assertOk()->call('setDoNotContact', true)->assertForbidden();
});

test('search finds by name, number and lead ID, within what the person may see', function () {
    foreach (['anith', '98400 55555', '5555', $this->lead->code] as $term) {
        Livewire::actingAs($this->priya)->test(GlobalSearch::class)->set('term', $term)->assertSee('Anitha R');
        Livewire::actingAs($this->colleague)->test(GlobalSearch::class)->set('term', $term)->assertDontSee('Anitha R')->assertSee('Nobody found');
    }
});

test('the first follow-up chip says when it waits for opening time', function (string $now, string $label) {
    $this->travelTo(CarbonImmutable::parse($now));
    Livewire::actingAs($this->priya)->test(Create::class)->assertViewHas('nextOptions', fn (array $options) => $options['in_15'][0] === $label);
})->with([['2026-12-21 11:00', 'In 15 min'], ['2026-12-21 07:00', 'When we open'], ['2026-12-21 21:00', 'When we open']]);

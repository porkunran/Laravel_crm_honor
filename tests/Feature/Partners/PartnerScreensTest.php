<?php

use App\Enums\ClaimStatus;
use App\Enums\CommissionStatus;
use App\Livewire\Leads\Create;
use App\Livewire\Leads\ExtrasSheet;
use App\Livewire\Leads\LogCallSheet;
use App\Livewire\Leads\Show;
use App\Livewire\Partners\Index;
use App\Livewire\Partners\PartnerSheet;
use App\Models\ChannelPartner;
use App\Models\Lead;
use App\Models\PartnerClaim;
use App\Models\PartnerCommission;
use Livewire\Livewire;

beforeEach(function () {
    [$this->manager, $this->priya] = managerWithExecutive();
    $this->ravi = ChannelPartner::factory()->create(['name' => 'Ravi Realty']);
    $this->project = projectWithUnits('A101');
    $this->project->update(['commission_type' => 'percent', 'commission_value' => 2]);
    $this->sheet = fn (string $step, ?int $id = null, $person = null) => Livewire::actingAs($person ?? $this->manager)->test(PartnerSheet::class)->dispatch('open-partner', step: $step, id: $id);
    $this->commission = function () {
        $lead = Lead::factory()->ownedBy($this->priya)->create(['project_id' => $this->project->id, 'channel_partner_id' => $this->ravi->id]);
        book($lead, ['unit_id' => $this->project->units()->value('id')]);

        return PartnerCommission::sole();
    };
});

test('managers keep the register; a mobile number is used once', function () {
    ($this->sheet)('broker')->set(['name' => 'Anand', 'mobile' => $this->ravi->phone])->call('save')->assertHasErrors('mobile')->set('mobile', '98410 22222')->call('save')->assertHasNoErrors()->assertDispatched('partners-updated');
    ($this->sheet)('broker', $this->ravi->id)->assertSet('name', 'Ravi Realty')->set('is_active', false)->call('save')->assertHasNoErrors();
    expect(ChannelPartner::count())->toBe(2)->and($this->ravi->fresh()->is_active)->toBeFalse();
    Livewire::test(Index::class)->assertSee('Anand')->set('search', 'ravi')->assertDontSee('Anand');
});

test('executives do not open the register, and managers do not set rates', function () {
    Livewire::actingAs($this->priya)->test(Index::class)->assertForbidden();
    ($this->sheet)('broker', person: $this->priya)->assertForbidden();
    $this->actingAs($this->priya)->get('/leads')->assertDontSee(route('partners'));
    ($this->sheet)('rates', $this->ravi->id)->assertSee('2%')->set('project_id', (string) $this->project->id)->call('save')->assertForbidden();
});

test('an admin gives a broker their own rate and takes it back', function () {
    $sheet = ($this->sheet)('rates', $this->ravi->id, admin())->set('project_id', (string) $this->project->id)->set('rate_type', 'fixed')->call('save')->assertHasErrors('rate_value')->set('rate_value', '75,000')->call('save')->assertHasNoErrors();
    expect((float) $this->ravi->rates()->sole()->commission_value)->toBe(75_000.0);
    $sheet->set('project_id', (string) $this->project->id)->assertSet('rate_type', 'fixed')->set('rate_type', '')->call('save')->assertHasNoErrors();
    expect($this->ravi->rates()->count())->toBe(0);
});

test('a commission is approved, then paid, by an admin only', function () {
    $commission = ($this->commission)();
    expect($commission->amount)->toBe(80_000);
    ($this->sheet)('approve', $commission->id)->assertForbidden();

    $admin = admin();
    ($this->sheet)('approve', $commission->id, $admin)->assertSet('amount', '80000')->set('amount', '75000')->call('save')->assertHasNoErrors();
    ($this->sheet)('pay', $commission->id, $admin)->call('save')->assertHasErrors('reference')->set('reference', 'UTR 991')->call('save')->assertHasNoErrors();
    expect($commission->fresh())->status->toBe(CommissionStatus::Paid)->amount->toBe(75_000);

    Livewire::test(Index::class)->set('tab', 'commissions')->assertSee('UTR 991')->call('choose', 'pending')->assertSee('No commissions here');
});

test('a lead form asks for the broker when the source is a channel partner', function () {
    Livewire::actingAs($this->priya)->test(Create::class)->assertDontSee('Search brokers')->set('source_id', (string) source('channel_partner')->id)->assertSee('Search brokers')
        ->set(['mobile' => '98400 12345', 'name' => 'Prem', 'project_id' => (string) $this->project->id, 'budget_max' => '45'])->call('save')->assertHasErrors(['channel_partner_id' => 'required'])->assertSee('Choose the broker who brought this customer')
        ->set('channel_partner_id', $this->ravi->id)->call('save')->assertHasNoErrors();
    expect(Lead::sole()->channel_partner_id)->toBe($this->ravi->id);
});

test('a broker added to a lead we had waits for the manager, who decides on the lead or the brokers page', function () {
    $lead = Lead::factory()->ownedBy($this->priya)->create();
    $add = fn () => Livewire::actingAs($this->priya)->test(ExtrasSheet::class)->dispatch('open-extras', lead: $lead->id, mode: 'broker')->call('save')->assertHasErrors('partner_id')->set('partner_id', $this->ravi->id)->call('save')->assertHasNoErrors();
    $add();
    Livewire::test(Show::class, ['lead' => $lead])->assertSee('A manager will decide')->call('decideClaim', true)->assertForbidden();
    Livewire::actingAs($this->manager)->test(Show::class, ['lead' => $lead])->call('decideClaim', false);
    expect(PartnerClaim::sole()->status)->toBe(ClaimStatus::Refused)->and($lead->fresh()->channel_partner_id)->toBeNull();

    $add();
    $claim = PartnerClaim::where('status', ClaimStatus::Pending)->sole();
    Livewire::actingAs(manager())->test(Index::class)->assertDontSee('Claims to decide')->call('decide', $claim->id, true)->assertForbidden();
    Livewire::actingAs($this->manager)->test(Index::class)->assertSee('Claims to decide')->call('decide', $claim->id, true);
    expect($lead->fresh()->channel_partner_id)->toBe($this->ravi->id);
});

test('an imported broker lead without a name is Incomplete, and the call log asks until it is given', function () {
    $lead = enquire(['source_id' => source('channel_partner')->id, 'project_id' => $this->project->id], $this->priya);
    $lead->update(['owner_id' => $this->priya->id]);
    $sheet = fn () => Livewire::actingAs($this->priya)->test(LogCallSheet::class)->dispatch('open-log-call', lead: $lead->id);
    $page = fn () => Livewire::actingAs($this->priya)->test(Show::class, ['lead' => $lead]);
    $page()->assertSee('Incomplete: broker');
    foreach ([App\Livewire\Leads\Index::class, App\Livewire\Customers\Index::class] as $list) {
        Livewire::test($list)->assertSee('Incomplete: broker');
    }

    // The call is never held back by the missing name; it is asked for again next time.
    $sheet()->assertSee('Which broker brought them?')->set('outcome', option('call_outcome.rnr')->id)->call('save')->assertHasNoErrors();
    $page()->assertSee('Incomplete: broker');

    $this->ravi->update(['is_active' => false]);
    $named = $sheet()->set('outcome', option('call_outcome.rnr')->id)->set('broker_id', $this->ravi->id)->call('save')->assertHasErrors('broker_id');
    $this->ravi->update(['is_active' => true]);
    $named->call('save')->assertHasNoErrors();
    expect($lead->fresh()->channel_partner_id)->toBe($this->ravi->id)->and(PartnerClaim::sole()->status)->toBe(ClaimStatus::Accepted)->and($lead->fresh()->missed_calls)->toBe(2);
    $page()->assertDontSee('Incomplete: broker');
    $sheet()->assertDontSee('Which broker brought them?');

    Livewire::actingAs(executive())->test(LogCallSheet::class)->dispatch('open-log-call', lead: $lead->id)->assertForbidden();
});

test('only broker leads ask for a broker, and a closing call does not', function () {
    $lead = Lead::factory()->ownedBy($this->priya)->create(['source_id' => source('walk_in')->id]);
    expect($lead->missingBroker())->toBeFalse();
    $lead->update(['source_id' => source('channel_partner')->id]);
    Livewire::actingAs($this->priya)->test(LogCallSheet::class)->dispatch('open-log-call', lead: $lead->id)->assertSee('Which broker')
        ->set('outcome', option('call_outcome.wrong_number')->id)->assertDontSee('Which broker')->call('save')->assertHasNoErrors();
    expect($lead->fresh()->missingBroker())->toBeFalse()->and(PartnerClaim::count())->toBe(0);
});

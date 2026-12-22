<?php

use App\Actions\Leads\ReassignLeads;
use App\Enums\AlertKind;
use App\Livewire\Leads\Index;
use App\Livewire\Leads\ReassignSheet;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;
use App\Notifications\LeadAlert;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    [$this->manager, $this->priya] = managerWithExecutive();
    $this->ravi = User::factory()->executive($this->priya->team)->create();
    $this->outsider = executive();
    $this->lead = fn (?User $owner) => tap(Lead::factory()->ownedBy($owner)->create(), fn (Lead $lead) => $lead->customer->update(['owner_id' => $owner?->id]));
    $this->move = app(ReassignLeads::class);
});

test('everything of one person moves in one step, with one alert', function () {
    $leads = collect([1, 2])->map(fn () => ($this->lead)($this->priya));
    $closed = Lead::factory()->ownedBy($this->priya)->lost()->create();
    $closed->customer->update(['owner_id' => $this->priya->id]);
    $other = ($this->lead)($this->outsider);
    $this->priya->update(['is_active' => false]);
    Notification::fake();

    expect($this->move->everythingOf($this->priya, $this->ravi, $this->manager))->toBe(['leads' => 2, 'customers' => 3]);

    foreach ($leads as $lead) {
        expect($lead->fresh()->owner_id)->toBe($this->ravi->id)->and($lead->nextFollowUp()->first()->assigned_to)->toBe($this->ravi->id)
            ->and($lead->customer->fresh()->owner_id)->toBe($this->ravi->id)->and(timelineOf($lead))->toBe(["Assigned to {$this->ravi->name}"]);
    }
    expect($closed->fresh()->owner_id)->toBe($this->priya->id)->and($closed->customer->fresh()->owner_id)->toBe($this->ravi->id)
        ->and($closed->customer->activities()->sole()->only('title', 'body', 'user_id'))->toBe(['title' => "Now looked after by {$this->ravi->name}", 'body' => "Was with {$this->priya->name}", 'user_id' => $this->manager->id])
        ->and($other->fresh()->owner_id)->toBe($this->outsider->id);

    Notification::assertSentToTimes($this->ravi, LeadAlert::class, 1);
    Notification::assertSentTo($this->ravi, LeadAlert::class, fn (LeadAlert $alert) => $alert->kind === AlertKind::Reassigned && $alert->title === 'Given to you: 2 leads' && str_contains($alert->body, '3 customers'));
    Notification::assertCount(1);
});

test('chosen leads move; closed ones, other teams\' and those already there do not', function () {
    [$mine, $already, $foreign] = [($this->lead)($this->priya), ($this->lead)($this->ravi), ($this->lead)($this->outsider)];
    $closed = Lead::factory()->ownedBy($this->priya)->lost()->create();
    $second = Lead::factory()->ownedBy($this->priya)->create();
    $second->customer->update(['owner_id' => $this->priya->id]);
    Lead::factory()->ownedBy($this->priya)->create(['customer_id' => $second->customer_id]);

    expect($this->move->chosen([$mine->id, $already->id, $foreign->id, $closed->id, $second->id], $this->ravi, $this->manager))->toBe(['leads' => 2, 'customers' => 1])
        ->and($foreign->fresh()->owner_id)->toBe($this->outsider->id)->and($closed->fresh()->owner_id)->toBe($this->priya->id)
        ->and($second->customer->fresh()->owner_id)->toBe($this->priya->id);
});

test('moves that make no sense are refused and change nothing', function () {
    $lead = ($this->lead)($this->priya);
    $gone = User::factory()->executive()->inactive()->create();

    expect(fn () => $this->move->everythingOf($this->priya, $this->priya, $this->manager))->toThrow(ValidationException::class, 'someone other than')
        ->and(fn () => $this->move->everythingOf($this->priya, $gone, $this->manager))->toThrow(ValidationException::class, 'no longer uses the CRM')
        ->and(fn () => $this->move->everythingOf($this->ravi, $this->priya, $this->manager))->toThrow(ValidationException::class, 'no open leads or customers')
        ->and(fn () => $this->move->chosen([$lead->id], $this->priya, $this->manager))->toThrow(ValidationException::class, 'Nothing to move')
        ->and($lead->fresh()->owner_id)->toBe($this->priya->id);
});

test('a manager ticks leads and gives them away', function () {
    [$one, $two] = [($this->lead)($this->priya), ($this->lead)($this->priya)];
    $list = Livewire::actingAs($this->manager)->test(Index::class)->call('startSelecting')->assertSee('0 selected')
        ->call('selectPage', [$one->id, $two->id])->assertSee('2 selected')->call('selectPage', [$one->id, $two->id])->assertSee('0 selected')
        ->set('selected', [(string) $one->id])->set('search', 'x')->assertSet('selected', []);

    Livewire::actingAs($this->manager)->test(ReassignSheet::class)->dispatch('open-reassign', leads: [(string) $one->id])->assertSee('1 lead selected')
        ->call('save')->assertHasErrors('to_id')->set('to_id', $this->outsider->id)->call('save')->assertHasErrors('to_id')
        ->set('to_id', $this->ravi->id)->call('save')->assertHasNoErrors()->assertSet('open', false)->assertDispatched('leads-reassigned');
    $list->dispatch('leads-reassigned')->assertSet('selecting', false);

    expect($one->fresh()->owner_id)->toBe($this->ravi->id)->and($two->fresh()->owner_id)->toBe($this->priya->id);
});

test('a manager moves everything of someone who left, only within the team', function () {
    ($this->lead)($this->priya);
    $this->priya->update(['is_active' => false]);

    Livewire::actingAs($this->manager)->test(ReassignSheet::class)->dispatch('open-reassign')->assertSee("{$this->priya->name} (deactivated)")->assertDontSee($this->outsider->name)
        ->call('save')->assertHasErrors(['from_id', 'to_id'])->set('from_id', $this->outsider->id)->set('to_id', $this->ravi->id)->call('save')->assertHasErrors('from_id')
        ->set('from_id', $this->priya->id)->assertSee('They have 1 lead and 1 customer')->call('save')->assertHasNoErrors()
        ->assertDispatched('snackbar', message: "1 lead and 1 customer moved to {$this->ravi->name}");
    expect(Customer::where('owner_id', $this->ravi->id)->count())->toBe(1);
});

test('executives cannot reassign', function () {
    Livewire::actingAs($this->priya)->test(Index::class)->assertDontSee('Reassign')->call('startSelecting')->assertForbidden();
    Livewire::actingAs($this->priya)->test(ReassignSheet::class)->dispatch('open-reassign')->assertForbidden();
    Livewire::actingAs($this->priya)->test(ReassignSheet::class)->call('save')->assertForbidden();
    expect($this->manager->can('reassign', Lead::class))->toBeTrue()->and($this->priya->can('reassign', Lead::class))->toBeFalse();
});

<?php

use App\Livewire\FollowUps\Index;
use App\Models\FollowUp;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00'));
    [$this->manager, $this->priya] = managerWithExecutive();
    $this->lead = enquire(actor: $this->priya, next: callAt('2027-03-12 11:30'));
    $this->followUp = $this->lead->nextFollowUp;
    $this->calendar = fn ($user) => Livewire::actingAs($user)->withQueryParams(['view' => 'month'])->test(Index::class);
});

test('dropping a follow-up on another day moves it at the same time', function () {
    ($this->calendar)($this->priya)->assertSee('11:30')->call('moveTo', $this->followUp->id, '2027-03-15')->assertHasNoErrors();

    expect($this->lead->fresh()->nextFollowUp->due_at->format('Y-m-d H:i'))->toBe('2027-03-15 11:30')
        ->and(FollowUp::where('lead_id', $this->lead->id)->where('status', 'open')->count())->toBe(1);
});

test('a time that has passed is refused', function (string $date) {
    ($this->calendar)($this->priya)->call('moveTo', $this->followUp->id, $date);

    expect($this->lead->fresh()->nextFollowUp->due_at->format('Y-m-d H:i'))->toBe('2027-03-12 11:30');
})->with(['2027-03-09', '2027-03-10']);

test('dragging counts as moving, so the third time tells the manager', function () {
    $calendar = ($this->calendar)($this->priya);

    foreach (['2027-03-15', '2027-03-16', '2027-03-17'] as $date) {
        $calendar->call('moveTo', $this->lead->fresh()->nextFollowUp->id, $date);
    }

    expect($this->manager->notifications()->count())->toBe(1);
});

test('nobody drags a follow-up of someone else', function () {
    ($this->calendar)(executive())->call('moveTo', $this->followUp->id, '2027-03-15')->assertForbidden();
});

test('a full day shows the first three and how many more', function () {
    foreach (range(1, 4) as $number) {
        enquire(['mobile' => "98400 7000{$number}"], $this->priya, callAt("2027-03-12 1{$number}:45"));
    }

    ($this->calendar)($this->priya)->assertViewHas('byDay', fn ($days) => $days['2027-03-12']->count() === 3)->assertSee('+2 more');
});

<?php

use App\Actions\Alerts\SendDueAlerts;
use App\Actions\FollowUps\CompleteFollowUp;
use App\Actions\FollowUps\RescheduleFollowUp;
use App\Actions\FollowUps\SetNextAction;
use App\Domain\Leads\NextStep;
use App\Enums\AlertKind;
use App\Enums\FollowUpStatus;
use App\Enums\FollowUpType;
use App\Enums\SystemStage;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Notifications\LeadAlert;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 11:00'));
    [$this->manager, $this->priya] = managerWithExecutive();
    $this->lead = Lead::factory()->ownedBy($this->priya)->create();
    $this->followUp = $this->lead->nextFollowUp;
    $this->complete = fn (mixed ...$rest) => app(CompleteFollowUp::class)->handle($this->followUp, $this->priya, ...$rest);
    $this->kinds = fn ($person) => Notification::sent($person, LeadAlert::class)->map(fn (LeadAlert $alert) => $alert->kind)->all();
});

test('done needs the next action or a close reason', function () {
    ($this->complete)(note: 'Spoke');
})->throws(ValidationException::class, 'Choose the next step');

test('done with a next step keeps exactly one next action', function () {
    ($this->complete)(note: 'Sent the plan', next: callAt('tomorrow 10:00'));

    expect($this->followUp->fresh()->only('status', 'outcome', 'closed_by'))->toBe(['status' => FollowUpStatus::Done, 'outcome' => 'Sent the plan', 'closed_by' => $this->priya->id])
        ->and($this->lead->followUps()->where('status', FollowUpStatus::Open)->count())->toBe(1);

    expect(fn () => ($this->complete)(next: callAt('tomorrow')))->toThrow(ValidationException::class, 'already finished');
});

test('done can close the lead instead', function () {
    ($this->complete)(close: ['outcome' => SystemStage::Lost, 'reason_id' => option('lost_reason.location')->id]);

    expect($this->lead->fresh()->isOpen())->toBeFalse()->and($this->followUp->fresh()->status)->toBe(FollowUpStatus::Done);
});

test('a finished visit moves the lead to visit done', function () {
    $this->followUp = app(SetNextAction::class)->handle($this->lead, new NextStep(FollowUpType::Visit, CarbonImmutable::now()->addHour()), $this->priya);
    ($this->complete)(next: callAt('2026-12-23 10:00'));

    expect($this->lead->fresh()->stage->system_meaning)->toBe(SystemStage::VisitDone);
});

test('the database refuses a second open follow-up on a lead', function () {
    FollowUp::create(['lead_id' => $this->lead->id, 'customer_id' => $this->lead->customer_id, 'type' => FollowUpType::Call, 'title' => 'Second', 'due_at' => now()]);
})->throws(UniqueConstraintViolationException::class);

test('moving keeps the history and tells the manager at the third move only', function () {
    Notification::fake();
    $followUp = $this->followUp;

    foreach (range(1, 4) as $day) {
        $followUp = app(RescheduleFollowUp::class)->handle($followUp, CarbonImmutable::now()->addDays($day), $this->priya, 'Travelling');
        expect(count(($this->kinds)($this->manager)))->toBe($day < 3 ? 0 : 1);
    }

    expect($followUp->move_count)->toBe(4)->and($followUp->title)->toBe('Follow-up call')->and($this->followUp->fresh()->status)->toBe(FollowUpStatus::Moved)
        ->and($this->lead->followUps()->count())->toBe(5)->and(($this->kinds)($this->manager))->toBe([AlertKind::MovedOften]);

    expect(fn () => app(RescheduleFollowUp::class)->handle($this->followUp, CarbonImmutable::now()->addDay(), $this->priya))->toThrow(ValidationException::class);
});

test('a new lead alerts the executive at 15 minutes and the manager at 60, once each', function () {
    $this->followUp->update(['due_at' => now()->addMonth()]);
    $lead = enquire(next: callAt('2026-12-30 10:00'));
    Notification::fake();
    $run = fn (int $minutes) => $this->travel($minutes)->minutes() ?? app(SendDueAlerts::class)->handle();

    $run(14);
    Notification::assertNothingSent();
    $run(1);
    $run(1);
    expect(($this->kinds)($this->priya))->toBe([AlertKind::NotContacted])->and(($this->kinds)($this->manager))->toBe([]);
    $run(44);
    $run(1);
    expect(($this->kinds)($this->manager))->toBe([AlertKind::NotContacted])->and($lead->owner_id)->toBe($this->priya->id);
});

test('a contacted lead raises no first-response alert', function () {
    $this->followUp->update(['due_at' => now()->addMonth()]);
    enquire(next: callAt('2026-12-30 10:00'))->update(['first_contacted_at' => now()]);
    Notification::fake();
    $this->travel(3)->hours();
    app(SendDueAlerts::class)->handle();

    Notification::assertNothingSent();
});

test('a follow-up is reminded, then alerted when late, then taken to the manager after 2 days', function () {
    Notification::fake();
    $run = function (string $at) {
        $this->travelTo(CarbonImmutable::parse($at));
        app(SendDueAlerts::class)->handle();
    };

    $run('2026-12-21 12:50');
    expect(($this->kinds)($this->priya))->toBe([AlertKind::DueSoon]);
    $run('2026-12-21 13:16');
    $run('2026-12-21 13:17');
    expect(($this->kinds)($this->priya))->toBe([AlertKind::DueSoon, AlertKind::Overdue])->and(timelineOf($this->lead))->toContain('Follow-up missed: Follow-up call');
    expect(($this->kinds)($this->manager))->toBe([]);
    $run('2026-12-23 13:01');
    expect(($this->kinds)($this->manager))->toBe([AlertKind::Overdue]);
});

test('system events do not keep a lead from going stale, and future prospects wait for their date', function () {
    $this->travel(8)->days();
    app(SendDueAlerts::class)->handle();
    expect(Lead::query()->stale(7)->pluck('id')->all())->toBe([$this->lead->id])->and($this->lead->fresh()->isStale(7))->toBeTrue();

    $this->lead->update(['call_status_id' => option('call_status.future_prospect')->id]);
    $this->lead->nextFollowUp()->first()->update(['due_at' => now()->addMonth()]);
    expect(Lead::query()->stale(7)->count())->toBe(0)->and($this->lead->fresh()->isStale(7))->toBeFalse();

    $this->travel(32)->days();
    expect(Lead::query()->stale(7)->count())->toBe(1);
});

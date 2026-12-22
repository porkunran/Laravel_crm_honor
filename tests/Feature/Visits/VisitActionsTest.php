<?php

use App\Actions\FollowUps\RescheduleFollowUp;
use App\Actions\Leads\AssignLead;
use App\Actions\Leads\CloseLead;
use App\Actions\Leads\LogCall;
use App\Actions\Visits\CheckInVisit;
use App\Actions\Visits\ConfirmVisit;
use App\Actions\Visits\EndVisitEarly;
use App\Actions\Visits\RescheduleVisit;
use App\Actions\Visits\SaveVisitFeedback;
use App\Actions\Visits\ScheduleVisit;
use App\Actions\Visits\SendVisitReminders;
use App\Enums\AlertKind;
use App\Enums\FollowUpType;
use App\Enums\SystemStage;
use App\Enums\VisitStatus;
use App\Mail\VisitMessage;
use App\Models\Lead;
use App\Models\SiteVisit;
use App\Models\User;
use App\Notifications\LeadAlert;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 11:00'));
    [$this->manager, $this->priya] = managerWithExecutive();
    $this->project = projectWithUnits('A101');
    $this->lead = Lead::factory()->ownedBy($this->priya)->create(['project_id' => $this->project->id]);
    $this->lead->customer->update(['email' => 'prem@example.com']);
    $this->schedule = fn (string $at = '2026-12-24 11:00', array $details = [], array $also = []) => app(ScheduleVisit::class)->handle($this->lead, CarbonImmutable::parse($at), $details, $this->priya, $also);
    $this->feedback = fn (SiteVisit $visit, array $data) => app(SaveVisitFeedback::class)->handle($visit, $data + ['interest' => 'hot'], $this->priya);
});

test('a visit becomes the next action, moves the stage and confirms to the customer', function () {
    Mail::fake();
    $visit = ($this->schedule)(details: ['visitors' => 3, 'pickup' => 'cab', 'pickup_address' => 'Adyar depot']);

    $lead = $this->lead->fresh();
    expect($lead->stage->system_meaning)->toBe(SystemStage::VisitScheduled)->and($lead->nextFollowUp->only('id', 'type'))->toBe(['id' => $visit->follow_up_id, 'type' => FollowUpType::Visit])
        ->and($visit->only('visitors', 'project_id', 'assigned_to'))->toBe(['visitors' => 3, 'project_id' => $this->project->id, 'assigned_to' => $this->priya->id]);
    Mail::assertQueued(VisitMessage::class, fn (VisitMessage $mail) => $mail->hasTo('prem@example.com') && str_contains($mail->render(), 'Thursday, 24/12/2026 at 11 am') && str_contains($mail->render(), 'Adyar depot'));

    expect(fn () => ($this->schedule)('2026-12-26 11:00'))->toThrow(ValidationException::class, 'already has a visit');
    expect(fn () => ($this->schedule)('2026-12-20 11:00'))->toThrow(ValidationException::class);
});

test('one trip covers the customer\'s other projects', function () {
    $second = Lead::factory()->ownedBy($this->priya)->create(['customer_id' => $this->lead->customer_id]);
    $colleagues = Lead::factory()->ownedBy(executive())->create(['customer_id' => $this->lead->customer_id]);
    ($this->schedule)(also: [$second->id, $colleagues->id]);

    expect(SiteVisit::pluck('lead_id')->all())->toBe([$this->lead->id, $second->id])->and($second->fresh()->stage->system_key)->toBe('stage.visit_scheduled');
});

test('a visit fixed in a call, moved as a follow-up or given to someone else stays one visit', function () {
    app(LogCall::class)->handle($this->lead, option('call_outcome.visit_fixed'), $this->priya, next: callAt('2026-12-24 11:00'));
    $visit = SiteVisit::sole();
    app(LogCall::class)->handle($this->lead, option('call_outcome.visit_fixed'), $this->priya, next: callAt('2026-12-25 11:00'));
    app(RescheduleFollowUp::class)->handle($this->lead->nextFollowUp()->first(), CarbonImmutable::parse('2026-12-26 16:00'), $this->priya);
    $ravi = User::factory()->executive($this->priya->team)->create();
    app(AssignLead::class)->handle($this->lead, $ravi, $this->manager);

    expect(SiteVisit::sole()->id)->toBe($visit->id)->and($visit->fresh()->only('scheduled_at', 'assigned_to', 'status'))->toEqual(['scheduled_at' => CarbonImmutable::parse('2026-12-26 16:00'), 'assigned_to' => $ravi->id, 'status' => VisitStatus::Scheduled]);

    app(LogCall::class)->handle($this->lead, option('call_outcome.connected'), $ravi, next: callAt('2026-12-23 10:00'));
    expect($visit->fresh()->status)->toBe(VisitStatus::Cancelled);
});

test('reminders go out a day and 2 hours before, once each', function () {
    ($this->schedule)();
    Mail::fake();
    Notification::fake();
    $run = function (string $at) {
        $this->travelTo(CarbonImmutable::parse($at));
        app(SendVisitReminders::class)->handle();
    };

    $run('2026-12-23 10:59');
    Mail::assertNothingQueued();
    $run('2026-12-23 11:00');
    $run('2026-12-23 11:01');
    Mail::assertQueuedCount(1);
    $run('2026-12-24 08:59');
    $run('2026-12-24 09:00');
    $run('2026-12-24 09:01');
    Mail::assertQueued(VisitMessage::class, fn (VisitMessage $mail) => $mail->kind === 'today');
    Mail::assertQueuedCount(2);
    expect(Notification::sent($this->priya, LeadAlert::class)->map->kind->all())->toBe([AlertKind::VisitReminder, AlertKind::VisitReminder]);
});

test('no reminder for a visit planned at the last minute, nor to someone who opted out', function () {
    ($this->schedule)('2026-12-21 12:30');
    Mail::fake();
    app(SendVisitReminders::class)->handle();
    Mail::assertNothingQueued();

    app(RescheduleVisit::class)->handle(SiteVisit::sole(), CarbonImmutable::parse('2026-12-28 11:00'), $this->priya);
    Mail::assertQueued(VisitMessage::class, fn (VisitMessage $mail) => $mail->kind === 'moved');
    $this->lead->customer->update(['do_not_contact_at' => now()]);
    $this->travelTo('2026-12-27 12:00');
    app(SendVisitReminders::class)->handle();
    Mail::assertQueuedCount(1);
});

test('check-in works on the day, with or without a location', function (?float $latitude, ?string $kept) {
    $visit = ($this->schedule)();
    app(ConfirmVisit::class)->handle($visit, $this->priya);
    expect($visit->fresh()->confirmed_at)->not->toBeNull();
    expect(fn () => app(CheckInVisit::class)->handle($visit, $this->priya))->toThrow(ValidationException::class, 'planned for');

    $this->travelTo('2026-12-24 10:50');
    app(CheckInVisit::class)->handle($visit, $this->priya, $latitude, 80.24);
    expect($visit->fresh()->check_in_latitude)->toBe($kept)->and($visit->fresh()->checked_in_at->format('H:i'))->toBe('10:50');
    expect(fn () => app(EndVisitEarly::class)->cancel($visit, 'x', $this->priya))->toThrow(ValidationException::class, 'already arrived');
})->with([[12.9716, '12.971600'], [null, null], [999.0, null]]);

test('a no-show leaves a call to fix a new date, and the new visit is a separate one', function () {
    $visit = ($this->schedule)();
    expect(fn () => app(EndVisitEarly::class)->noShow($visit, $this->priya))->toThrow(ValidationException::class, 'not started');

    $this->travelTo('2026-12-24 12:00');
    app(EndVisitEarly::class)->noShow($visit, $this->priya);
    expect($visit->fresh()->status)->toBe(VisitStatus::NoShow)->and($this->lead->nextFollowUp()->sole()->title)->toBe('Fix a new visit date (did not come)');

    ($this->schedule)('2026-12-26 11:00');
    expect(SiteVisit::orderBy('id')->pluck('status')->all())->toBe([VisitStatus::NoShow, VisitStatus::Scheduled]);
});

test('cancelling tells the customer and leaves a call', function () {
    $visit = ($this->schedule)();
    Mail::fake();
    app(EndVisitEarly::class)->cancel($visit, 'Heavy rain', $this->priya);

    expect($visit->fresh()->only('status', 'close_note'))->toBe(['status' => VisitStatus::Cancelled, 'close_note' => 'Heavy rain'])->and($this->lead->nextFollowUp()->sole()->type)->toBe(FollowUpType::Call);
    Mail::assertQueued(VisitMessage::class, 1);
});

test('feedback closes the visit and sets what comes next', function (string $step, ?string $stage, ?string $type) {
    $visit = ($this->schedule)();
    expect(fn () => ($this->feedback)($visit, ['next_step' => $step, 'next_at' => now()->toImmutable()->addDay()]))->toThrow(ValidationException::class, 'not taken place');
    $this->travelTo('2026-12-24 12:00');

    if ($step !== 'lost') {
        expect(fn () => ($this->feedback)($visit, ['next_step' => $step]))->toThrow(ValidationException::class, 'Choose when');
    }

    $feedback = ($this->feedback)($visit, [
        'next_step' => $step, 'next_at' => $step === 'lost' ? null : CarbonImmutable::parse('2026-12-26 10:00'), 'reason_id' => option('lost_reason.location')->id, 'unit_ids' => [$this->project->units()->value('id'), projectWithUnits('Z9')->units()->value('id')],
        'objection_ids' => [option('objection.price')->id], 'liked' => 'Sea breeze', 'needs_loan' => true, 'loan_amount' => 3_000_000,
    ]);

    $lead = $this->lead->fresh();
    expect($visit->fresh()->status)->toBe(VisitStatus::Done)->and($lead->stage->system_key)->toBe($stage)->and($lead->nextFollowUp?->type->value)->toBe($type)
        ->and($feedback->units->pluck('number')->all())->toBe(['A101'])->and($feedback->objections->pluck('label')->all())->toBe(['Price'])
        ->and($lead->statusHistory()->where('to_stage_id', option('stage.visit_done')->id)->exists())->toBeTrue()
        ->and(SiteVisit::where('status', VisitStatus::Scheduled)->count())->toBe($step === 'second_visit' ? 1 : 0);

    expect(fn () => ($this->feedback)($visit, ['next_step' => 'lost']))->toThrow(ValidationException::class);
})->with([['negotiation', 'stage.negotiation', 'call'], ['second_visit', 'stage.visit_done', 'visit'], ['follow_up', 'stage.visit_done', 'call'], ['lost', 'stage.lost', null]]);

test('closing the lead calls off its visit', function () {
    $visit = ($this->schedule)();
    app(CloseLead::class)->handle($this->lead, SystemStage::Lost, ['reason_id' => option('lost_reason.location')->id], $this->priya);
    expect($visit->fresh()->status)->toBe(VisitStatus::Cancelled);
});

test('visits belong to those who work the lead', function () {
    $visit = ($this->schedule)();

    foreach ([[$this->priya, true], [$this->manager, true], [admin(), true], [executive(), false], [manager(), false]] as [$person, $may]) {
        expect($person->can('update', $visit))->toBe($may)->and(SiteVisit::query()->visibleTo($person)->exists())->toBe($may);
    }

    expect($this->priya->can('export', SiteVisit::class))->toBeFalse()->and($this->manager->can('export', SiteVisit::class))->toBeTrue();
});

<?php

use App\Actions\Activities\AddNote;
use App\Actions\Activities\LogWhatsAppOpened;
use App\Actions\Activities\SendLeadEmail;
use App\Actions\FollowUps\SetNextAction;
use App\Actions\Leads\LogCall;
use App\Actions\Settings\UpdateSettings;
use App\Domain\Leads\NextStep;
use App\Enums\AlertKind;
use App\Enums\FollowUpStatus;
use App\Enums\FollowUpType;
use App\Enums\SystemStage;
use App\Livewire\Settings\General;
use App\Mail\LeadMessage;
use App\Notifications\LeadAlert;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 11:00'));
    [$this->manager, $this->priya] = managerWithExecutive();
    $this->lead = enquire();
    $this->log = fn (string $outcome, mixed ...$rest) => app(LogCall::class)->handle($this->lead, option("call_outcome.{$outcome}"), $this->priya, ...$rest);
});

test('the first answered call stops the clock, moves New to Contacted and sets the next action', function () {
    $lead = ($this->log)('connected', note: 'Likes Tower B', next: callAt('tomorrow 10:00'));

    expect($lead->stage->system_meaning)->toBe(SystemStage::Contacted)->and($lead->first_contacted_at)->not->toBeNull()
        ->and($lead->call_status_id)->toBeNull()->and($lead->nextFollowUp->due_at->format('d H:i'))->toBe('22 10:00')
        ->and($lead->followUps()->where('status', FollowUpStatus::Done)->count())->toBe(1)
        ->and(array_slice(timelineOf($lead), -4))->toBe(['Call', 'Stage: New → Contacted', 'Follow-up done: First call', 'Next: Call back']);
});

test('an answered call without a next step is refused and nothing is saved', function () {
    expect(fn () => ($this->log)('connected'))->toThrow(ValidationException::class, 'Choose when to follow up next');
    expect($this->lead->fresh()->first_contacted_at)->toBeNull()->and(timelineOf($this->lead))->not->toContain('Call');
});

test('missed calls retry after 2 hours, the next day and 3 days, then go to the manager', function () {
    Notification::fake();
    $seen = [];

    foreach (range(1, 4) as $ignored) {
        $lead = ($this->log)('rnr');
        $seen[] = [$lead->callStatusLabel(), $lead->nextFollowUp->due_at->format('d/m H:i')];
        $this->travelTo($lead->nextFollowUp->due_at);
    }

    expect($seen)->toBe([['RNR 1', '21/12 13:00'], ['RNR 2', '22/12 13:00'], ['RNR 3', '25/12 13:00'], ['Not responding', '25/12 14:00']])
        ->and($lead->nextFollowUp->type)->toBe(FollowUpType::ManagerReview)->and($lead->nextFollowUp->assigned_to)->toBe($this->manager->id)
        ->and($lead->isOpen())->toBeTrue();
    Notification::assertSentTo($this->manager, LeadAlert::class, fn (LeadAlert $alert) => $alert->kind === AlertKind::ManagerReview);

    $lead = ($this->log)('connected', next: callAt('2026-12-28 10:00'));
    expect($lead->missed_calls)->toBe(0)->and($lead->call_status_id)->toBeNull()->and($lead->nextFollowUp->assigned_to)->toBe($this->priya->id);
});

test('a retry that would fall after 8 pm moves to 9 am', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 18:30'));

    expect(($this->log)('rnr')->nextFollowUp->due_at->format('d H:i'))->toBe('22 09:00');
});

test('a missed confirmation call leaves the agreed visit in place', function () {
    app(SetNextAction::class)->handle($this->lead, new NextStep(FollowUpType::Visit, CarbonImmutable::now()->addDay()), $this->priya);

    $lead = ($this->log)('rnr');
    expect($lead->nextFollowUp->type)->toBe(FollowUpType::Visit)->and($lead->callStatusLabel())->toBe('RNR 1');

    $lead = ($this->log)('connected', keepCurrent: true);
    expect($lead->nextFollowUp->type)->toBe(FollowUpType::Visit);
});

test('each other outcome sets the stage, status and next action', function () {
    $lead = ($this->log)('callback', next: callAt('today 16:00'));
    expect($lead->callStatus->system_key)->toBe('call_status.callback');

    $lead = ($this->log)('future_prospect', next: callAt('2027-03-01 10:00'));
    expect($lead->callStatus->system_key)->toBe('call_status.future_prospect')->and($lead->nextFollowUp->due_at->format('Y-m'))->toBe('2027-03');

    $lead = ($this->log)('visit_fixed', next: callAt('2026-12-26 11:30'));
    expect($lead->stage->system_meaning)->toBe(SystemStage::VisitScheduled)->and($lead->nextFollowUp->type)->toBe(FollowUpType::Visit)->and($lead->call_status_id)->toBeNull();

    $lead = ($this->log)('not_interested', lostReasonId: option('lost_reason.location')->id);
    expect($lead->stage->system_meaning)->toBe(SystemStage::Lost)->and($lead->closeReason())->toBe('Location')->and($lead->nextFollowUp)->toBeNull();

    expect(fn () => ($this->log)('connected', next: callAt('tomorrow')))->toThrow(ValidationException::class, 'already closed');
});

test('a future prospect needs a date and a visit needs a time', function (string $outcome) {
    ($this->log)($outcome);
})->with(['future_prospect', 'visit_fixed'])->throws(ValidationException::class);

test('a wrong number disqualifies the lead', function () {
    expect(($this->log)('wrong_number')->disqualifyReason->system_key)->toBe('disqualify_reason.invalid_contact');
});

test('a next step in the past is refused', function () {
    ($this->log)('connected', next: callAt('yesterday 10:00'));
})->throws(ValidationException::class, 'Pick a time from now on');

test('WhatsApp gives a ready link and is logged as opened', function () {
    $link = app(LogWhatsAppOpened::class)->handle($this->lead, 'Hello Prem & family', $this->priya);

    expect($link)->toBe('https://wa.me/919840012345?text=Hello%20Prem%20%26%20family')
        ->and($this->lead->fresh()->first_contacted_at)->not->toBeNull()->and(timelineOf($this->lead))->toContain('WhatsApp opened');
});

test('email goes to the customer with replies to the executive', function () {
    Mail::fake();
    expect(fn () => app(SendLeadEmail::class)->handle($this->lead, 'Hi', 'Text', $this->priya))->toThrow(ValidationException::class, 'no email yet');

    $this->lead->customer->update(['email' => 'prem@example.com']);
    app(SendLeadEmail::class)->handle($this->lead, 'Price sheet', "Hello <b>\nPrices attached", $this->priya);

    Mail::assertQueued(LeadMessage::class, fn (LeadMessage $mail) => $mail->hasTo('prem@example.com') && $mail->hasReplyTo($this->priya->email) && str_contains($mail->render(), '&lt;b&gt;'));
    expect(timelineOf($this->lead))->toContain('Email sent');
});

test('notes are added and the timeline cannot be changed or removed', function () {
    $note = app(AddNote::class)->handle($this->lead, 'Wife decides', $this->priya);

    expect($note->body)->toBe('Wife decides')
        ->and(fn () => $note->update(['body' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => $note->delete())->toThrow(LogicException::class);
});

test('the gaps and the number of retries follow the setting', function () {
    app(UpdateSettings::class)->handle(['leads.retry_gaps' => '30h, 2D'], admin());
    Notification::fake();
    $seen = [];

    foreach (range(1, 3) as $ignored) {
        $lead = ($this->log)('rnr');
        $seen[] = [$lead->callStatusLabel(), $lead->nextFollowUp->due_at->format('d/m H:i')];
        $this->travelTo($lead->nextFollowUp->due_at);
    }

    expect($seen)->toBe([['RNR 1', '22/12 17:00'], ['RNR 2', '24/12 17:00'], ['Not responding', '24/12 18:00']]);
    Notification::assertSentTo($this->manager, LeadAlert::class);
});

test('only a list of gaps is accepted', function (string $typed, bool $fine) {
    $screen = Livewire::actingAs(admin())->test(General::class)->set('values.leads_retry_gaps', $typed)->call('save');

    $fine ? $screen->assertHasNoErrors() : $screen->assertHasErrors('values.leads_retry_gaps')->assertSee('such as 2h, 1d, 3d');
})->with([['2h, 1d, 3d', true], ['4h', true], ['1h,2h,3h,1d,2d,3d', true], ['', false], ['2 weeks', false], ['0h', false], ['2h 1d', false], ['1h,1h,1h,1h,1h,1h,1h', false]]);

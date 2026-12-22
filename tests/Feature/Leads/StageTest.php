<?php

use App\Actions\Customers\SaveRequirement;
use App\Actions\Customers\SetDoNotContact;
use App\Actions\Leads\ChangeStage;
use App\Actions\Leads\CloseLead;
use App\Actions\Leads\SetLeadPriority;
use App\Enums\AlertKind;
use App\Enums\FollowUpStatus;
use App\Enums\FollowUpType;
use App\Enums\SystemStage;
use App\Models\Booking;
use App\Models\Lead;
use App\Models\Locality;
use App\Notifications\LeadAlert;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    [$this->manager, $this->priya] = managerWithExecutive();
    $this->lead = Lead::factory()->ownedBy($this->priya)->create();
});

test('a lead moves forwards and back, and every move is recorded', function () {
    $change = app(ChangeStage::class);
    $change->handle($this->lead, option('stage.negotiation'), $this->priya, 'Offer discussed');
    $change->handle($this->lead, option('stage.qualified'), $this->priya);

    expect($this->lead->fresh()->stage->system_key)->toBe('stage.qualified')
        ->and($this->lead->statusHistory()->pluck('note')->all())->toBe(['Offer discussed', null])
        ->and(timelineOf($this->lead))->toBe(['Stage: Contacted → Negotiation', 'Stage: Negotiation → Qualified'])
        ->and($this->lead->nextFollowUp()->count())->toBe(1);
});

test('visit scheduled needs a date, which becomes the next action', function () {
    $change = app(ChangeStage::class);
    expect(fn () => $change->handle($this->lead, option('stage.visit_scheduled'), $this->priya))->toThrow(ValidationException::class, 'date and time of the visit');

    $change->handle($this->lead, option('stage.visit_scheduled'), $this->priya, visitAt: CarbonImmutable::now()->addDays(2));
    expect($this->lead->fresh()->nextFollowUp->type)->toBe(FollowUpType::Visit)->and($this->lead->followUps()->count())->toBe(2);
});

test('closed stages are refused here', function () {
    app(ChangeStage::class)->handle($this->lead, option('stage.lost'), $this->priya);
})->throws(ValidationException::class, 'Won, Lost or Disqualified');

test('won records the booking and tells the manager', function () {
    Notification::fake();
    app(CloseLead::class)->handle($this->lead, SystemStage::Won, ['unit_label' => 'B504', 'agreement_value' => 4_620_000, 'booking_amount' => 200_000, 'booked_on' => '2026-12-20'], $this->priya);

    $lead = $this->lead->fresh();
    expect($lead->isOpen())->toBeFalse()->and($lead->stage->system_meaning)->toBe(SystemStage::Won)->and($lead->nextFollowUp)->toBeNull()
        ->and(Booking::sole()->only('lead_id', 'project_id', 'agreement_value', 'booked_by'))->toBe(['lead_id' => $lead->id, 'project_id' => $lead->project_id, 'agreement_value' => 4_620_000, 'booked_by' => $this->priya->id])
        ->and($lead->followUps()->sole()->status)->toBe(FollowUpStatus::Cancelled);
    Notification::assertSentTo($this->manager, LeadAlert::class, fn (LeadAlert $alert) => $alert->kind === AlertKind::Booking);
});

test('won can close the other open leads this person works, and leaves a colleague\'s alone', function () {
    $mine = Lead::factory()->ownedBy($this->priya)->create(['customer_id' => $this->lead->customer_id]);
    $theirs = Lead::factory()->ownedBy(executive())->create(['customer_id' => $this->lead->customer_id]);

    app(CloseLead::class)->handle($this->lead, SystemStage::Won, ['unit_label' => 'A1', 'agreement_value' => 5_000_000, 'booking_amount' => 100_000, 'close_others' => true], $this->priya);

    expect($mine->fresh()->lostReason->system_key)->toBe('lost_reason.bought_other_project')->and($theirs->fresh()->isOpen())->toBeTrue();
});

test('a lead without a project can only be won for a chosen one', function () {
    $lead = Lead::factory()->ownedBy($this->priya)->create(['project_id' => null]);
    $booking = ['unit_label' => 'A1', 'agreement_value' => 5_000_000, 'booking_amount' => 100_000];

    expect(fn () => app(CloseLead::class)->handle($lead, SystemStage::Won, $booking, $this->priya))->toThrow(ValidationException::class);
    expect($lead->fresh()->isOpen())->toBeTrue();

    app(CloseLead::class)->handle($lead, SystemStage::Won, $booking + ['project_id' => $this->lead->project_id], $this->priya);
    expect($lead->fresh()->project_id)->toBe($this->lead->project_id);
});

test('lost and disqualified need a reason from their own list', function () {
    $close = app(CloseLead::class);
    expect(fn () => $close->handle($this->lead, SystemStage::Lost, [], $this->priya))->toThrow(ValidationException::class, 'Choose a reason');
    expect(fn () => $close->handle($this->lead, SystemStage::Lost, ['reason_id' => option('disqualify_reason.spam')->id], $this->priya))->toThrow(ValidationException::class);

    $close->handle($this->lead, SystemStage::Lost, ['reason_id' => option('lost_reason.budget_mismatch')->id], $this->priya);
    $lead = $this->lead->fresh();
    expect($lead->closeReason())->toBe('Budget mismatch')->and($lead->closed_from_stage_id)->toBe(option('stage.contacted')->id)
        ->and($lead->requirement->is_active)->toBeTrue();

    expect(fn () => $close->handle($lead, SystemStage::Lost, ['reason_id' => option('lost_reason.location')->id], $this->priya))->toThrow(ValidationException::class, 'already closed');

    $other = Lead::factory()->ownedBy($this->priya)->create();
    $close->handle($other, SystemStage::Disqualified, ['reason_id' => option('disqualify_reason.spam')->id], $this->priya);
    expect($other->fresh()->stage->system_meaning)->toBe(SystemStage::Disqualified);
});

test('opting out closes every open lead of the customer, from either side', function (bool $fromLead) {
    Lead::factory()->count(2)->ownedBy(executive())->create(['customer_id' => $this->lead->customer_id]);

    $fromLead
        ? app(CloseLead::class)->handle($this->lead, SystemStage::Lost, ['reason_id' => option('lost_reason.opted_out')->id], $this->priya)
        : app(SetDoNotContact::class)->handle($this->lead->customer, true, $this->priya);

    expect($this->lead->customer->fresh()->do_not_contact_at)->not->toBeNull()
        ->and(Lead::query()->open()->count())->toBe(0)->and(Lead::query()->where('lost_reason_id', option('lost_reason.opted_out')->id)->count())->toBe(3);

    app(SetDoNotContact::class)->handle($this->lead->customer, false, $this->priya);
    expect($this->lead->customer->fresh()->do_not_contact_at)->toBeNull();
})->with(['by closing a lead' => true, 'on the customer' => false]);

test('a complete requirement qualifies a contacted lead', function () {
    $save = fn (array $data) => app(SaveRequirement::class)->handle($this->lead->customer, $this->lead->requirement, $data, $this->priya);

    $save(['bhk' => 3]);
    expect($this->lead->fresh()->stage->system_key)->toBe('stage.contacted');

    $save(['bhk' => 3, 'locality_ids' => [Locality::firstWhere('name', 'Perungudi')->id]]);
    expect($this->lead->fresh()->stage->system_key)->toBe('stage.qualified')
        ->and(timelineOf($this->lead))->toContain('Requirement updated');
});

test('high priority is set once and recorded', function () {
    app(SetLeadPriority::class)->handle($this->lead, true, $this->priya);
    app(SetLeadPriority::class)->handle($this->lead, true, $this->priya);

    expect($this->lead->fresh()->is_high_priority)->toBeTrue()->and(timelineOf($this->lead))->toBe(['Marked high priority']);
});

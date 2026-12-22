<?php

use App\Actions\Bookings\AddBookingDocument;
use App\Actions\Bookings\CancelBooking;
use App\Actions\Bookings\RecordBookingStep;
use App\Actions\Bookings\RecordPayment;
use App\Actions\Bookings\RemoveBookingDocument;
use App\Actions\Bookings\SaveApplicants;
use App\Actions\Bookings\SaveLoan;
use App\Actions\Bookings\SavePaymentPlan;
use App\Actions\Bookings\SendBookingReminders;
use App\Actions\Bookings\VoidPayment;
use App\Actions\Inventory\BlockUnit;
use App\Actions\Projects\SavePaymentPlanTemplate;
use App\Domain\Bookings\BookingLedger;
use App\Enums\AlertKind;
use App\Enums\CommissionStatus;
use App\Enums\CommissionType;
use App\Enums\PermissionName;
use App\Enums\SystemStage;
use App\Enums\UnitStatus;
use App\Mail\PaymentDueMessage;
use App\Models\AuditEntry;
use App\Models\Booking;
use App\Models\ChannelPartner;
use App\Models\Lead;
use App\Models\Payment;
use App\Notifications\LeadAlert;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 11:00'));
    [$this->manager, $this->priya] = managerWithExecutive();
    $this->project = projectWithUnits('A101', 'A102');
    $this->unit = $this->project->units()->where('number', 'A101')->sole();
    $this->lead = Lead::factory()->ownedBy($this->priya)->create(['project_id' => $this->project->id]);
    $this->mode = option('payment_mode.upi')->id;
});

test('a booking marks the unit Booked and the lead Won, creates the commission and copies the payment plan', function () {
    $this->project->update(['commission_type' => CommissionType::Percent, 'commission_value' => 2]);
    $this->lead->update(['channel_partner_id' => ChannelPartner::factory()->create()->id]);

    $booking = book($this->lead, ['unit_id' => $this->unit->id, 'co_applicant' => 'Divya K', 'payment_mode_id' => $this->mode, 'payment_reference' => 'UPI-1']);

    expect($this->unit->fresh()->status)->toBe(UnitStatus::Booked)->and($this->lead->fresh()->stage->system_meaning)->toBe(SystemStage::Won)
        ->and($booking->only('unit_label', 'code'))->toBe(['unit_label' => 'A101', 'code' => sprintf('BK-%04d', $booking->id)])
        ->and($booking->commission->only('amount', 'status'))->toBe(['amount' => 80_000, 'status' => CommissionStatus::Pending])
        ->and($booking->applicants->pluck('name')->all())->toBe([$this->lead->customer->name, 'Divya K'])
        ->and($booking->payments->sole()->only('amount', 'reference'))->toBe(['amount' => 200_000, 'reference' => 'UPI-1'])
        ->and((int) $booking->milestones->sum('amount'))->toBe(4_000_000)
        ->and($booking->milestones->take(3)->map(fn ($milestone) => $milestone->due_on?->format('d/m'))->all())->toBe(['21/12', '20/01', null]);
});

test('the second booking of a unit fails with a clear message and changes nothing', function () {
    $other = Lead::factory()->ownedBy($this->priya)->create(['project_id' => $this->project->id]);
    book($this->lead, ['unit_id' => $this->unit->id]);

    expect(fn () => book($other, ['unit_id' => $this->unit->id]))->toThrow(ValidationException::class, 'Unit A101 has just been booked. Choose another unit.');
    expect($other->fresh()->isOpen())->toBeTrue()->and($other->nextFollowUp()->count())->toBe(1)->and(Booking::count())->toBe(1);
});

test('the database itself refuses two live bookings of one unit', function () {
    $first = book($this->lead, ['unit_id' => $this->unit->id]);
    $lead = Lead::factory()->ownedBy($this->priya)->create(['project_id' => $this->project->id]);

    Booking::create(['lead_id' => $lead->id, 'customer_id' => $lead->customer_id] + $first->only('project_id', 'unit_id', 'booked_by', 'unit_label', 'agreement_value', 'booking_amount', 'booked_on'));
})->throws(UniqueConstraintViolationException::class);

test('a blocked unit is booked only by the customer it is held for', function () {
    app(BlockUnit::class)->handle($this->unit, $this->lead, $this->priya);
    $other = Lead::factory()->ownedBy($this->priya)->create(['project_id' => $this->project->id]);
    expect(fn () => book($other, ['unit_id' => $this->unit->id]))->toThrow(ValidationException::class, 'blocked for another customer');

    book($this->lead, ['unit_id' => $this->unit->id]);
    expect($this->unit->fresh()->only('status', 'blocked_for_lead_id'))->toBe(['status' => UnitStatus::Booked, 'blocked_for_lead_id' => null]);
});

test('a booking needs a unit of its own project and a sensible booking amount', function (array $data, string $message) {
    $data = isset($data['foreign']) ? ['unit_id' => projectWithUnits('Z1')->units()->value('id')] : $data;
    expect(fn () => book($this->lead, $data + ['unit_id' => $this->unit->id]))->toThrow(ValidationException::class, $message);
    expect($this->lead->fresh()->isOpen())->toBeTrue()->and($this->unit->fresh()->status)->toBe(UnitStatus::Available);
})->with([[['unit_id' => null], 'Choose the unit'], [['foreign' => true], 'is not in'], [['booking_amount' => 5_000_000], "can't be more than the agreement value"]]);

test('the project\'s own plan is used, and must add up to 100%', function () {
    $save = app(SavePaymentPlanTemplate::class);
    expect(fn () => $save->handle($this->project, [['title' => 'All', 'percent' => 90, 'days' => 0]], admin()))->toThrow(ValidationException::class, '90%');

    $save->handle($this->project, [['title' => 'Now', 'percent' => 33.33, 'days' => 0], ['title' => 'Later', 'percent' => 66.67, 'days' => '']], admin());
    $booking = book($this->lead, ['unit_id' => $this->unit->id, 'agreement_value' => 4_000_001]);
    expect($booking->milestones->map->only('title', 'amount')->all())->toBe([['title' => 'Now', 'amount' => 1_333_200], ['title' => 'Later', 'amount' => 2_666_801]]);
});

test('payments fill the milestones from the top; wrong ones are taken back with a reason', function () {
    $booking = book($this->lead, ['unit_id' => $this->unit->id]);
    $pay = fn (int $amount) => app(RecordPayment::class)->handle($booking, ['amount' => $amount, 'paid_on' => '2026-12-21', 'mode_id' => $this->mode], $this->priya);
    $ledger = fn () => BookingLedger::for($booking->fresh(['milestones', 'payments']));

    $payment = $pay(400_000);
    expect(array_column($ledger()->lines, 'paid'))->toBe([400_000, 200_000, 0, 0, 0, 0])->and(array_column($ledger()->lines, 'status'))->toBe(['paid', 'upcoming', 'later', 'later', 'later', 'later'])
        ->and($ledger()->received)->toBe(600_000)->and($ledger()->overdue)->toBe(0);
    expect(fn () => $pay(3_400_001))->toThrow(ValidationException::class, 'Only ₹34,00,000 is still to be paid');

    app(VoidPayment::class)->handle($payment, 'Entered twice', $this->manager);
    expect($ledger()->received)->toBe(200_000)->and(Payment::withTrashed()->find($payment->id)->void_reason)->toBe('Entered twice');

    $this->travelTo('2026-12-22 10:00');
    expect($ledger()->overdue)->toBe(200_000)->and($ledger()->overdueSince()->format('d/m'))->toBe('21/12');
});

test('the plan is editable but must match the agreement value; a new date brings a new reminder', function () {
    $booking = book($this->lead, ['unit_id' => $this->unit->id]);
    $first = $booking->milestones->first();
    $first->update(['reminded_at' => now()]);
    $save = fn (array $rows) => app(SavePaymentPlan::class)->handle($booking, $rows, $this->priya);

    expect(fn () => $save([['title' => 'All', 'amount' => 3_900_000]]))->toThrow(ValidationException::class, '₹1,00,000 less');
    $save([['id' => $first->id, 'title' => 'Now', 'amount' => 1_000_000, 'due_on' => '2027-01-05'], ['title' => 'Rest', 'amount' => 3_000_000]]);
    expect($booking->milestones()->pluck('title')->all())->toBe(['Now', 'Rest'])->and($first->fresh()->reminded_at)->toBeNull();
});

test('payment reminders go out once, 7 days before, to the customer, the executive and the CRM team', function () {
    $this->lead->customer->update(['email' => 'prem@example.com']);
    $crm = executive();
    $crm->givePermissionTo(PermissionName::ManageBookingDocuments->value);
    $booking = book($this->lead, ['unit_id' => $this->unit->id, 'booking_amount' => 400_000]);
    Notification::fake();
    Mail::fake();
    $run = function (string $at) {
        $this->travelTo(CarbonImmutable::parse($at));
        app(SendBookingReminders::class)->handle();
    };

    $run('2027-01-12 09:00');
    Mail::assertNothingQueued();
    $run('2027-01-13 09:00');
    $run('2027-01-14 09:00');
    Mail::assertQueuedCount(1);
    Mail::assertQueued(PaymentDueMessage::class, fn (PaymentDueMessage $mail) => $mail->hasTo('prem@example.com') && str_contains($mail->render(), '₹4,00,000') && str_contains($mail->render(), '20/01/2027'));

    foreach ([$this->priya, $crm] as $person) {
        expect(Notification::sent($person, LeadAlert::class)->map->kind->all())->toBe([AlertKind::PaymentDue]);
    }

    Notification::fake();
    $run('2027-01-20 09:00');
    Notification::assertNothingSent();
    $run('2027-01-21 09:00');
    $run('2027-01-22 09:00');
    expect(Notification::sent($this->priya, LeadAlert::class)->map->kind->all())->toBe([AlertKind::PaymentOverdue, AlertKind::PaymentOverdue]);

    app(RecordPayment::class)->handle($booking, ['amount' => 400_000, 'paid_on' => '2027-01-22', 'mode_id' => $this->mode], $this->priya);
    Notification::fake();
    $run('2027-01-23 09:00');
    Notification::assertNothingSent();
});

test('a loan waiting more than 15 days for its sanction is raised once', function () {
    $booking = book($this->lead, ['unit_id' => $this->unit->id, 'booking_amount' => 400_000]);
    expect(fn () => app(SaveLoan::class)->handle($booking, ['bank' => 'HDFC', 'amount' => 9_000_000, 'status' => 'applied'], $this->priya))->toThrow(ValidationException::class);
    app(SaveLoan::class)->handle($booking, ['bank' => 'HDFC', 'amount' => 3_000_000, 'status' => 'applied', 'applied_on' => '2026-12-21', 'sanctioned_on' => ''], $this->priya);
    Notification::fake();

    foreach (['2027-01-05', '2027-01-06', '2027-01-07'] as $day) {
        $this->travelTo($day.' 09:00');
        app(SendBookingReminders::class)->handle();
    }

    expect(Notification::sent($this->priya, LeadAlert::class)->map->kind->all())->toBe([AlertKind::LoanPending]);
});

test('registration sells the unit, after which it cannot be cancelled', function () {
    $booking = book($this->lead, ['unit_id' => $this->unit->id]);
    $step = app(RecordBookingStep::class);
    $step->agreement($booking, '2026-12-21', $this->priya);
    $step->registration($booking, '2026-12-21', 'Neelankarai', '1234/2026', $this->priya);
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Sold)->and($booking->fresh()->statusLabel())->toBe('Registered');

    $step->handover($booking, '2026-12-21', $this->priya);
    expect($booking->fresh()->statusLabel())->toBe('Handed over');
    expect(fn () => app(CancelBooking::class)->handle($booking, ['reason' => 'x', 'refund_amount' => 0], $this->manager))->toThrow(ValidationException::class, 'registered');
});

test('cancelling frees the unit, makes the lead Lost, reverses the commission and records the refund', function () {
    $this->lead->update(['channel_partner_id' => ChannelPartner::factory()->create()->id]);
    $booking = book($this->lead, ['unit_id' => $this->unit->id]);
    Notification::fake();
    $cancel = app(CancelBooking::class);

    expect(fn () => $cancel->handle($booking, ['reason' => 'Job loss', 'refund_amount' => 300_000], $this->manager))->toThrow(ValidationException::class, 'Only ₹2,00,000 was received');
    $cancel->handle($booking, ['reason' => 'Job loss', 'refund_amount' => 150_000], $this->manager);

    $lead = $this->lead->fresh();
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Available)->and($lead->closeReason())->toBe('Booking cancelled')->and($lead->stage->system_meaning)->toBe(SystemStage::Lost)
        ->and($booking->commission()->first()->status)->toBe(CommissionStatus::Reversed)->and($booking->fresh()->statusLabel())->toBe('Cancelled');
    Notification::assertSentTo($this->priya, LeadAlert::class, fn (LeadAlert $alert) => $alert->kind === AlertKind::BookingCancelled);

    expect(fn () => $cancel->handle($booking, ['reason' => 'again', 'refund_amount' => 0], $this->manager))->toThrow(ValidationException::class, 'cancelled');
    $cancel->refunded($booking, '2026-12-21', $this->manager);
    expect($booking->fresh()->refunded_on->format('d/m'))->toBe('21/12');

    $next = Lead::factory()->ownedBy($this->priya)->create(['project_id' => $this->project->id]);
    expect(book($next, ['unit_id' => $this->unit->id])->unit_id)->toBe($this->unit->id);
});

test('applicants are saved with the main one first', function () {
    $booking = book($this->lead, ['unit_id' => $this->unit->id, 'co_applicant' => 'Divya']);
    $main = $booking->applicants->first();
    app(SaveApplicants::class)->handle($booking, [['id' => $main->id, 'name' => 'Karthik N', 'phone' => '98400 11111'], ['name' => 'Mohan', 'relation' => 'Father']], $this->priya);

    expect($booking->applicants()->get()->map->only('name', 'is_primary')->all())->toBe([['name' => 'Karthik N', 'is_primary' => true], ['name' => 'Mohan', 'is_primary' => false]])->and($main->fresh()->phone)->toBe('+919840011111');
});

test('KYC files stay outside the web root, open only to the CRM team, and every download is audited', function () {
    Storage::fake('local');
    $booking = book($this->lead, ['unit_id' => $this->unit->id]);
    $admin = admin();
    $document = app(AddBookingDocument::class)->handle($booking, option('document_type.pan'), UploadedFile::fake()->createWithContent('Prem PAN.pdf', '%PDF-1.4 test'), $admin);

    Storage::disk('local')->assertExists($document->path);
    expect($document->path)->not->toContain('Prem')->and(timelineOf($this->lead))->toContain('Document added: PAN')->and(config('filesystems.disks.local.root'))->not->toContain('public');

    $url = route('bookings.document', [$booking, $document]);
    $this->get($url)->assertRedirect('/login');

    foreach ([$this->priya, $this->manager, executive()] as $person) {
        $this->actingAs($person)->get($url)->assertForbidden();
    }

    expect(AuditEntry::where('event', 'document_downloaded')->count())->toBe(0);
    $this->actingAs($admin)->get($url)->assertOk()->assertDownload('Prem PAN.pdf');
    expect(AuditEntry::where('event', 'document_downloaded')->sole()->only('causer_id', 'log_name'))->toBe(['causer_id' => $admin->id, 'log_name' => 'bookings']);

    $this->priya->givePermissionTo(PermissionName::ManageBookingDocuments->value);
    $this->actingAs($this->priya->fresh())->get($url)->assertOk();
    $other = book(Lead::factory()->ownedBy($this->priya)->create(['project_id' => $this->project->id]), ['unit_id' => $this->project->units()->where('number', 'A102')->value('id')]);
    $this->get(route('bookings.document', [$other, $document]))->assertNotFound();

    app(RemoveBookingDocument::class)->handle($document, $admin);
    $this->get($url)->assertNotFound();
});

test('who works on a booking', function () {
    $booking = book($this->lead, ['unit_id' => $this->unit->id]);
    $crm = executive();
    $crm->givePermissionTo(PermissionName::ManageBookingDocuments->value);

    expect($this->priya->can('update', $booking))->toBeTrue()->and($this->priya->can('cancel', $booking))->toBeFalse()->and($this->priya->can('manageDocuments', $booking))->toBeFalse()
        ->and($this->manager->can('cancel', $booking))->toBeTrue()->and($this->manager->can('manageDocuments', $booking))->toBeFalse()
        ->and($crm->can('update', $booking))->toBeTrue()->and($crm->can('cancel', $booking))->toBeFalse()
        ->and(manager()->can('view', $booking))->toBeFalse()->and(executive()->can('update', $booking))->toBeFalse()
        ->and(Booking::query()->visibleTo($crm)->count())->toBe(1)->and(Booking::query()->visibleTo(executive())->count())->toBe(0);
});

<?php

use App\Enums\PermissionName;
use App\Enums\UnitStatus;
use App\Livewire\Access\People;
use App\Livewire\Bookings\Index;
use App\Livewire\Bookings\Show;
use App\Livewire\Bookings\StepSheet;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    [$this->manager, $this->priya] = managerWithExecutive();
    $this->project = projectWithUnits('A101');
    $this->unit = $this->project->units()->sole();
    $this->booking = book(Lead::factory()->ownedBy($this->priya)->create(['project_id' => $this->project->id]), ['unit_id' => $this->unit->id]);
    $this->step = fn (string $step, ?User $person = null, ?int $payment = null) => Livewire::actingAs($person ?? $this->priya)->test(StepSheet::class)->dispatch('open-booking-step', booking: $this->booking->id, step: $step, payment: $payment);
});

test('a payment is recorded and only a manager can take it back', function () {
    ($this->step)('payment')->call('save')->assertHasErrors(['amount', 'mode_id'])->set(['amount' => '90 L', 'mode_id' => (string) option('payment_mode.upi')->id])->call('save')->assertHasErrors('amount')
        ->set('amount', '4,00,000')->call('save')->assertHasNoErrors()->assertDispatched('booking-updated');
    expect((int) $this->booking->payments()->sum('amount'))->toBe(600_000);

    $payment = $this->booking->payments()->where('amount', 400_000)->sole();
    ($this->step)('void', payment: $payment->id)->assertForbidden();
    ($this->step)('void', $this->manager, $payment->id)->call('save')->assertHasErrors('reason')->set('reason', 'Cheque bounced')->call('save')->assertHasNoErrors();
    expect((int) $this->booking->payments()->sum('amount'))->toBe(200_000);
});

test('the schedule is edited and must add up to the agreement value', function () {
    $sheet = ($this->step)('plan')->set('milestones', [['id' => null, 'title' => 'On booking', 'amount' => '2 L', 'due_on' => null]])->call('save')->assertHasErrors('milestones');
    $sheet->call('addMilestone')->set('milestones.1', ['id' => null, 'title' => 'At handover', 'amount' => '38 L', 'due_on' => today()->addYear()->toDateString()])->call('save')->assertHasNoErrors();
    expect($this->booking->milestones()->pluck('amount')->all())->toBe([200_000, 3_800_000]);
    ($this->step)('plan')->call('removeMilestone', 0)->assertCount('milestones', 1);
});

test('applicants, loan, agreement, registration and handover are saved', function () {
    ($this->step)('applicants')->call('addApplicant')->call('save')->assertHasErrors('applicants.1.name')->set('applicants.1.name', 'Meena')->set('applicants.1.relation', 'Spouse')->call('save')->assertHasNoErrors();
    ($this->step)('applicants')->call('removeApplicant', 0)->assertCount('applicants', 2)->call('removeApplicant', 1)->assertCount('applicants', 1);
    ($this->step)('loan')->set(['bank' => 'HDFC', 'loan_amount' => '30 L', 'applied_on' => today()->toDateString()])->call('save')->assertHasNoErrors();
    ($this->step)('agreement')->set('on', today()->subYear()->toDateString())->call('save')->assertHasErrors('on')->set('on', today()->toDateString())->call('save')->assertHasNoErrors();
    ($this->step)('registration')->call('save')->assertHasErrors(['office', 'document_number'])->set(['office' => 'Neelankarai', 'document_number' => '4521/2026'])->call('save')->assertHasNoErrors();
    ($this->step)('handover')->call('save')->assertHasNoErrors();

    $booking = $this->booking->fresh();
    expect($booking->applicants->pluck('name'))->toContain('Meena')->and($booking->loan->amount)->toBe(3_000_000)->and($booking->registration_number)->toBe('4521/2026')->and($booking->handed_over_on)->not->toBeNull()->and($this->unit->fresh()->status)->toBe(UnitStatus::Sold);
});

test('a booking is cancelled by a manager with its refund paid later; the executive cannot', function () {
    ($this->step)('cancel')->assertForbidden();
    ($this->step)('cancel', $this->manager)->assertSet('refund_amount', '200000')->call('save')->assertHasErrors('reason')->set(['reason' => 'Loan refused', 'refund_amount' => '1,50,000'])->call('save')->assertHasNoErrors();
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Available)->and($this->booking->fresh()->refund_amount)->toBe(150_000);

    Livewire::test(Index::class)->call('choose', 'refunds')->assertSee('to pay');
    ($this->step)('refund', $this->manager)->call('save')->assertHasNoErrors();
    expect($this->booking->fresh()->refunded_on)->not->toBeNull();
    ($this->step)('payment', $this->manager)->set(['amount' => '1 L', 'mode_id' => (string) option('payment_mode.upi')->id])->call('save')->assertHasErrors('booking');
});

test('KYC files are for admins and the CRM team, and every download is logged', function () {
    Storage::fake('local');
    $crm = executive();
    $crm->givePermissionTo(PermissionName::ManageBookingDocuments->value);

    foreach ([$this->priya, $this->manager] as $person) {
        ($this->step)('document', $person)->assertForbidden();
    }

    ($this->step)('document', $crm)->set('file', UploadedFile::fake()->create('virus.exe', 10))->call('save')->assertHasErrors(['file', 'type_id'])
        ->set(['type_id' => (string) option('document_type.pan')->id, 'file' => UploadedFile::fake()->create('pan.pdf', 50, 'application/pdf')])->call('save')->assertHasNoErrors();
    $document = $this->booking->documents()->sole();
    $url = route('bookings.document', [$this->booking, $document]);

    Livewire::actingAs($this->priya)->test(Show::class, ['booking' => $this->booking])->assertSee('Uploaded')->assertDontSee($url)->assertDontSee('pan.pdf')->call('removeDocument', $document->id)->assertForbidden();
    $this->actingAs($this->priya)->get($url)->assertForbidden();
    $this->actingAs($crm)->get($url)->assertDownload('pan.pdf');
    $this->assertDatabaseHas('activity_log', ['event' => 'document_downloaded', 'causer_id' => $crm->id]);

    Livewire::actingAs($crm)->test(Show::class, ['booking' => $this->booking])->assertSee('pan.pdf')->call('removeDocument', $document->id);
    expect($this->booking->documents()->count())->toBe(0);
});

test('the list finds late payments and missing papers, and shows people only their own', function () {
    $this->booking->milestones()->orderBy('sort_order')->first()->update(['amount' => 300_000, 'due_on' => today()->subDay()]);
    Livewire::actingAs($this->priya)->test(Index::class)->assertSee($this->booking->customer->name)->assertViewHas('counts', fn (array $counts) => $counts['overdue'] === 1 && $counts['documents'] === 1 && $counts['cancelled'] === 0)
        ->call('choose', 'overdue')->assertSee('₹1 L overdue')->set('search', 'BK-'.str_pad((string) $this->booking->id, 4, '0', STR_PAD_LEFT))->assertSee('A101')->set('search', 'nobody')->assertSee('No bookings match');

    $stranger = executive();
    Livewire::actingAs($stranger)->test(Index::class)->assertDontSee($this->booking->customer->name);
    Livewire::actingAs($stranger)->test(Show::class, ['booking' => $this->booking])->assertForbidden();
    ($this->step)('payment', $stranger)->assertForbidden();
});

test('admins put someone in the CRM team and take them out, on the record', function () {
    $form = Livewire::actingAs(admin())->test(People::class)->call('edit', $this->priya->id)->assertSet('booking_documents', false)->set('booking_documents', true)->call('save')->assertHasNoErrors();
    expect($this->priya->fresh()->can(PermissionName::ManageBookingDocuments->value))->toBeTrue();
    $this->assertDatabaseHas('activity_log', ['event' => 'document_access_changed', 'subject_id' => $this->priya->id]);

    $form->call('edit', $this->priya->id)->assertSet('booking_documents', true)->set('booking_documents', false)->call('save');
    expect($this->priya->fresh()->can(PermissionName::ManageBookingDocuments->value))->toBeFalse();
});

<?php

namespace App\Livewire\Bookings;

use App\Actions\Bookings\AddBookingDocument;
use App\Actions\Bookings\CancelBooking;
use App\Actions\Bookings\RecordBookingStep;
use App\Actions\Bookings\RecordPayment;
use App\Actions\Bookings\SaveApplicants;
use App\Actions\Bookings\SaveLoan;
use App\Actions\Bookings\SavePaymentPlan;
use App\Actions\Bookings\VoidPayment;
use App\Domain\Bookings\BookingLedger;
use App\Domain\Support\MasterData;
use App\Domain\Support\Money;
use App\Domain\Support\PhoneNumber;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Booking;
use App\Models\BookingApplicant;
use App\Models\MasterDataOption;
use App\Models\PaymentMilestone;
use App\Rules\BookingRules;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Every change to a booking, one step at a time. */
class StepSheet extends Component
{
    use WithActor, WithFileUploads, WithFormFeedback;

    /** step => [title, save button, message once saved, who may] */
    public const STEPS = [
        'payment' => ['Record payment', 'Save payment', 'Payment saved', 'update'],
        'void' => ['Remove payment', 'Remove payment', 'Payment removed', 'cancel'],
        'plan' => ['Payment schedule', 'Save schedule', 'Payment schedule saved', 'update'],
        'applicants' => ['Applicants', 'Save applicants', 'Applicants saved', 'update'],
        'loan' => ['Home loan', 'Save loan', 'Loan saved', 'update'],
        'document' => ['Add document', 'Upload', 'Document added', 'manageDocuments'],
        'agreement' => ['Agreement signed', 'Save', 'Agreement recorded', 'update'],
        'registration' => ['Registration', 'Save', 'Registration recorded. The unit is Sold.', 'update'],
        'handover' => ['Handover', 'Save', 'Handover recorded', 'update'],
        'cancel' => ['Cancel booking', 'Cancel this booking', 'Booking cancelled. The unit is available again.', 'cancel'],
        'refund' => ['Refund paid', 'Save', 'Refund recorded', 'cancel'],
    ];

    public const LABELS = [
        'amount' => 'Amount', 'paid_on' => 'Paid on', 'mode_id' => 'Paid by', 'reference' => 'Reference', 'reason' => 'Why', 'refund_amount' => 'Refund', 'refunded_on' => 'Paid back on', 'bank' => 'Bank', 'loan_amount' => 'Loan amount', 'loan_status' => 'Status',
        'applied_on' => 'Applied on', 'sanctioned_on' => 'Sanctioned on', 'disbursed_on' => 'Disbursed on', 'type_id' => 'Kind', 'file' => 'File', 'on' => 'Date', 'office' => 'Sub-registrar office', 'document_number' => 'Document number',
    ];

    public bool $open = false;

    #[Locked]
    public ?int $bookingId = null;

    #[Locked]
    public string $step = 'payment';

    #[Locked]
    public ?int $paymentId = null;

    public string $amount = '';

    public ?string $paid_on = null;

    public string $mode_id = '';

    public string $reference = '';

    public string $reason = '';

    public string $refund_amount = '';

    public ?string $refunded_on = null;

    /** @var list<array{id: int|null, title: string, amount: string, due_on: string|null}> */
    public array $milestones = [];

    /** @var list<array{id: int|null, name: string, relation: string, phone: string, email: string}> */
    public array $applicants = [];

    public string $bank = '';

    public string $loan_amount = '';

    public string $loan_status = 'applied';

    public ?string $applied_on = null;

    public ?string $sanctioned_on = null;

    public ?string $disbursed_on = null;

    public string $type_id = '';

    public mixed $file = null;

    public ?string $on = null;

    public string $office = '';

    public string $document_number = '';

    #[On('open-booking-step')]
    public function show(int $booking, string $step, ?int $payment = null): void
    {
        abort_unless(array_key_exists($step, self::STEPS), 404);
        $this->bookingId = $booking;
        $this->step = $step;
        $record = $this->booking();

        $this->reset('paymentId', 'amount', 'mode_id', 'reference', 'reason', 'refund_amount', 'refunded_on', 'milestones', 'applicants', 'bank', 'loan_amount', 'loan_status', 'applied_on', 'sanctioned_on', 'disbursed_on', 'type_id', 'file', 'office', 'document_number');
        $this->paid_on = $this->on = today()->toDateString();
        $this->clearFormFeedback();
        $this->fillFrom($record, $payment);
        $this->open = true;
    }

    public function addMilestone(): void
    {
        $this->milestones[] = ['id' => null, 'title' => '', 'amount' => '', 'due_on' => null];
    }

    public function removeMilestone(int $index): void
    {
        unset($this->milestones[$index]);
        $this->milestones = array_values($this->milestones);
    }

    public function addApplicant(): void
    {
        $this->applicants[] = ['id' => null, 'name' => '', 'relation' => '', 'phone' => '', 'email' => ''];
    }

    public function removeApplicant(int $index): void
    {
        // The first is the main applicant.
        if ($index > 0) {
            unset($this->applicants[$index]);
            $this->applicants = array_values($this->applicants);
        }
    }

    public function save(): void
    {
        $booking = $this->booking();

        $this->submit(function () use ($booking) {
            $data = $this->validate(BookingRules::for($this->step, $booking), BookingRules::messages());
            $this->apply($booking, $data);
        });

        $this->reset('file');
        $this->open = false;
        $this->notify(self::STEPS[$this->step][2]);
        $this->dispatch('booking-updated');
    }

    public function render(MasterData $masterData): View
    {
        $booking = $this->open ? $this->booking() : null;

        return view('livewire.bookings.step-sheet', [
            'booking' => $booking,
            'ledger' => $booking ? BookingLedger::for($booking) : null,
            'payment' => $booking && $this->paymentId ? $booking->payments->find($this->paymentId) : null,
            'planTotal' => array_sum(array_map(fn (array $row) => Money::parse($row['amount']) ?? 0, $this->milestones)),
            'modes' => $masterData->labels('payment_mode'),
            'types' => $masterData->labels('document_type'),
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function apply(Booking $booking, array $data): void
    {
        $actor = $this->actor();
        $steps = app(RecordBookingStep::class);

        match ($this->step) {
            'payment' => app(RecordPayment::class)->handle($booking, ['amount' => (int) Money::parse($data['amount']), 'paid_on' => $data['paid_on'], 'mode_id' => (int) $data['mode_id'], 'reference' => $data['reference'] ?: null], $actor),
            'void' => app(VoidPayment::class)->handle($booking->payments()->findOrFail($this->paymentId), $data['reason'], $actor),
            'plan' => app(SavePaymentPlan::class)->handle($booking, array_values(array_map(fn (array $row) => ['id' => $row['id'], 'title' => $row['title'], 'amount' => (int) Money::parse($row['amount']), 'due_on' => $row['due_on']], $data['milestones'])), $actor),
            'applicants' => app(SaveApplicants::class)->handle($booking, array_values($data['applicants']), $actor),
            'loan' => app(SaveLoan::class)->handle($booking, ['bank' => trim($data['bank']), 'amount' => (int) Money::parse($data['loan_amount']), 'status' => $data['loan_status'], 'applied_on' => $data['applied_on'], 'sanctioned_on' => $data['sanctioned_on'], 'disbursed_on' => $data['disbursed_on']], $actor),
            'document' => app(AddBookingDocument::class)->handle($booking, MasterDataOption::findOrFail((int) $data['type_id']), $this->file, $actor),
            'agreement' => $steps->agreement($booking, $data['on'], $actor),
            'registration' => $steps->registration($booking, $data['on'], $data['office'], $data['document_number'], $actor),
            'handover' => $steps->handover($booking, $data['on'], $actor),
            'cancel' => app(CancelBooking::class)->handle($booking, ['reason' => $data['reason'], 'refund_amount' => $this->refund($data['refund_amount']), 'refunded_on' => $data['refunded_on']], $actor),
            'refund' => app(CancelBooking::class)->refunded($booking, $data['refunded_on'], $actor),
            default => abort(404),
        };
    }

    /** "0" means nothing is paid back; everything else is read like any other amount. */
    private function refund(string $text): int
    {
        return trim($text) === '0' ? 0 : Money::parse($text) ?? throw ValidationException::withMessages(['refund_amount' => 'Enter an amount such as 2 L or 2,00,000']);
    }

    private function fillFrom(Booking $booking, ?int $payment): void
    {
        $loan = $booking->loan;

        match ($this->step) {
            'void' => $this->paymentId = $booking->payments()->findOrFail($payment)->id,
            'plan' => $this->milestones = array_values($booking->milestones->map(fn (PaymentMilestone $row) => ['id' => $row->id, 'title' => $row->title, 'amount' => (string) $row->amount, 'due_on' => $row->due_on?->toDateString()])->all()),
            'applicants' => $this->applicants = array_values($booking->applicants->map(fn (BookingApplicant $row) => ['id' => $row->id, 'name' => $row->name, 'relation' => (string) $row->relation, 'phone' => PhoneNumber::display($row->phone), 'email' => (string) $row->email])->all()),
            'loan' => $loan ? $this->fill(['bank' => $loan->bank, 'loan_amount' => (string) $loan->amount, 'loan_status' => $loan->status->value, 'applied_on' => $loan->applied_on?->toDateString(), 'sanctioned_on' => $loan->sanctioned_on?->toDateString(), 'disbursed_on' => $loan->disbursed_on?->toDateString()]) : null,
            'agreement' => $this->on = ($booking->agreement_on ?? today())->toDateString(),
            'handover' => $this->on = ($booking->handed_over_on ?? today())->toDateString(),
            'registration' => $this->fill(['on' => ($booking->registered_on ?? today())->toDateString(), 'office' => (string) $booking->registration_office, 'document_number' => (string) $booking->registration_number]),
            'cancel' => $this->refund_amount = (string) BookingLedger::for($booking)->received,
            'refund' => $this->refunded_on = today()->toDateString(),
            default => null,
        };
    }

    /** The booking, with the right to do this step checked on every request. */
    private function booking(): Booking
    {
        $booking = Booking::with(['customer', 'project', 'lead', 'milestones', 'payments', 'applicants', 'loan'])->findOrFail($this->bookingId);
        $this->authorize(self::STEPS[$this->step][3], $booking);

        return $booking;
    }
}

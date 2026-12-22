<?php

namespace App\Actions\Bookings;

use App\Actions\Activities\LogActivity;
use App\Domain\Bookings\BookingLock;
use App\Domain\Support\Money;
use App\Enums\ActivityType;
use App\Enums\LoanStatus;
use App\Models\Booking;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The customer's home loan: applied, sanctioned, then disbursed. */
class SaveLoan
{
    public function __construct(private readonly LogActivity $log) {}

    /** @param  array{bank: string, amount: int, status: string, applied_on?: string|null, sanctioned_on?: string|null, disbursed_on?: string|null}  $data */
    public function handle(Booking $booking, array $data, User $actor): Loan
    {
        return DB::transaction(function () use ($booking, $data, $actor) {
            $booking = BookingLock::active($booking);

            if ($data['amount'] > $booking->agreement_value) {
                throw ValidationException::withMessages(['loan_amount' => 'The loan can\'t be more than the agreement value of '.Money::full($booking->agreement_value)]);
            }

            $loan = $booking->loan ?? new Loan(['booking_id' => $booking->id]);
            $loan->fill(array_map(fn (mixed $value) => $value === '' ? null : $value, $data));

            if ($loan->isDirty(['status', 'applied_on'])) {
                $loan->pending_alerted_at = null;
            }

            $loan->save();
            $this->log->handle($booking->lead, ActivityType::Booking, 'Home loan: '.LoanStatus::from($data['status'])->label(), $actor, "{$loan->bank} · ".Money::full($loan->amount));

            return $loan;
        });
    }
}

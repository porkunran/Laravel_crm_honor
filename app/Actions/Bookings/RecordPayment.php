<?php

namespace App\Actions\Bookings;

use App\Actions\Activities\LogActivity;
use App\Domain\Bookings\BookingLedger;
use App\Domain\Bookings\BookingLock;
use App\Domain\Support\Money;
use App\Enums\ActivityType;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Records money received. It counts towards the milestones from the top. */
class RecordPayment
{
    public function __construct(private readonly LogActivity $log) {}

    /** @param  array{amount: int, paid_on: string, mode_id: int, reference?: string|null}  $data */
    public function handle(Booking $booking, array $data, User $actor): Payment
    {
        return DB::transaction(function () use ($booking, $data, $actor) {
            $booking = BookingLock::active($booking);
            $balance = BookingLedger::for($booking)->balance;

            if ($data['amount'] > $balance) {
                throw ValidationException::withMessages(['amount' => $balance === 0 ? 'The full agreement value is already received' : 'Only '.Money::full($balance).' is still to be paid']);
            }

            $payment = $booking->payments()->create(['amount' => $data['amount'], 'paid_on' => $data['paid_on'], 'mode_id' => $data['mode_id'], 'reference' => $data['reference'] ?? null, 'recorded_by' => $actor->id]);
            $this->log->handle($booking->lead, ActivityType::Booking, 'Payment received: '.Money::full($payment->amount), $actor, implode(' · ', array_filter([$payment->paid_on->format('d/m/Y'), $payment->mode?->label, $payment->reference])));

            return $payment;
        });
    }
}

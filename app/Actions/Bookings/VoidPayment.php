<?php

namespace App\Actions\Bookings;

use App\Actions\Activities\LogActivity;
use App\Domain\Bookings\BookingLock;
use App\Domain\Support\Money;
use App\Enums\ActivityType;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Takes back a payment entered by mistake. The row and the reason are kept. */
class VoidPayment
{
    public function __construct(private readonly LogActivity $log) {}

    public function handle(Payment $payment, string $reason, User $actor): void
    {
        DB::transaction(function () use ($payment, $reason, $actor) {
            $booking = BookingLock::active($payment->booking);
            $payment->update(['void_reason' => trim($reason), 'voided_by' => $actor->id]);
            $payment->delete();

            $this->log->handle($booking->lead, ActivityType::Booking, 'Payment removed: '.Money::full($payment->amount), $actor, $reason);
            activity('bookings')->performedOn($booking)->causedBy($actor)->event('payment_voided')
                ->withProperties(['old' => ['amount' => $payment->amount, 'paid_on' => $payment->paid_on->format('d/m/Y')], 'attributes' => ['reason' => $reason]])->log("Removed a payment from {$booking->code}");
        });
    }
}

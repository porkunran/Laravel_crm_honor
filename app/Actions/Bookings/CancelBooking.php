<?php

namespace App\Actions\Bookings;

use App\Actions\Activities\LogActivity;
use App\Actions\Customers\FulfilRequirement;
use App\Actions\Leads\MoveToStage;
use App\Actions\Partners\ReverseCommission;
use App\Domain\Bookings\BookingLedger;
use App\Domain\Bookings\BookingLock;
use App\Domain\Inventory\UnitTransition;
use App\Domain\Support\MasterData;
use App\Domain\Support\Money;
use App\Enums\ActivityType;
use App\Enums\UnitStatus;
use App\Events\BookingCancelled;
use App\Models\Booking;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Cancels a booking: the unit is free again, the lead becomes Lost ("Booking cancelled"), what they need is matched again and the commission is reversed. */
class CancelBooking
{
    public function __construct(
        private readonly MoveToStage $move,
        private readonly ReverseCommission $reverseCommission,
        private readonly FulfilRequirement $fulfil,
        private readonly MasterData $masterData,
        private readonly LogActivity $log,
    ) {}

    /** @param  array{reason: string, refund_amount: int, refunded_on?: string|null}  $data */
    public function handle(Booking $booking, array $data, User $actor): Booking
    {
        return DB::transaction(function () use ($booking, $data, $actor) {
            $booking = BookingLock::active($booking);
            $lead = Lead::query()->lockForUpdate()->findOrFail($booking->lead_id);

            if ($booking->registered_on) {
                throw ValidationException::withMessages(['reason' => 'This unit is registered in the customer\'s name, so the booking can\'t be cancelled here']);
            }

            $received = BookingLedger::for($booking)->received;

            if ($data['refund_amount'] > $received) {
                throw ValidationException::withMessages(['refund_amount' => 'Only '.Money::full($received).' was received, so the refund can\'t be more']);
            }

            $booking->update(['cancelled_at' => now(), 'cancelled_by' => $actor->id, 'cancel_reason' => trim($data['reason']), 'refund_amount' => $data['refund_amount'], 'refunded_on' => ($data['refunded_on'] ?? null) ?: null]);

            if ($booking->unit_id) {
                UnitTransition::apply(UnitTransition::lock($booking->unit_id), UnitStatus::Available);
            }

            $this->reverseCommission->handle($booking);
            $this->fulfil->undo($booking);

            $reason = $this->masterData->option('lost_reason.booking_cancelled');
            $this->move->handle($lead, $this->masterData->option('stage.lost'), $actor, trim($data['reason']), ['lost_reason_id' => $reason->id, 'closed_at' => now()], "Lost: {$reason->label}");
            $this->log->handle($lead, ActivityType::Booking, "Booking cancelled: {$booking->unit_label}", $actor, trim($data['reason'])."\nRefund ".Money::full($data['refund_amount']));

            event(new BookingCancelled($booking, $actor));

            return $booking;
        });
    }

    /** The refund is often paid later than the cancellation. */
    public function refunded(Booking $booking, string $on, User $actor): void
    {
        DB::transaction(function () use ($booking, $on, $actor) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            if ($booking->isActive() || ! $booking->refund_amount) {
                throw ValidationException::withMessages(['refunded_on' => 'This booking has no refund to pay']);
            }

            $booking->update(['refunded_on' => $on]);
            $this->log->handle($booking->lead, ActivityType::Booking, 'Refund paid: '.Money::full($booking->refund_amount), $actor);
        });
    }
}

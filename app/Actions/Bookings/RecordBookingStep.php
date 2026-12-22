<?php

namespace App\Actions\Bookings;

use App\Actions\Activities\LogActivity;
use App\Domain\Bookings\BookingLock;
use App\Domain\Inventory\UnitTransition;
use App\Enums\ActivityType;
use App\Enums\UnitStatus;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The dated steps after a booking: agreement signed, registration (the unit becomes Sold) and handover. */
class RecordBookingStep
{
    public function __construct(private readonly LogActivity $log) {}

    public function agreement(Booking $booking, string $on, User $actor): Booking
    {
        return $this->save($booking, ['agreement_on' => $on], 'Agreement signed', null, $actor);
    }

    public function registration(Booking $booking, string $on, string $office, string $number, User $actor): Booking
    {
        return $this->save($booking, ['registered_on' => $on, 'registration_office' => trim($office), 'registration_number' => trim($number)], 'Registered', trim($office).' · document '.trim($number), $actor);
    }

    public function handover(Booking $booking, string $on, User $actor): Booking
    {
        return $this->save($booking, ['handed_over_on' => $on], 'Handed over', null, $actor);
    }

    /** @param  array<string, string>  $values */
    private function save(Booking $booking, array $values, string $title, ?string $body, User $actor): Booking
    {
        return DB::transaction(function () use ($booking, $values, $title, $body, $actor) {
            $booking = BookingLock::active($booking);
            $booking->update($values);

            if ($booking->registered_on && $booking->unit_id && ($unit = UnitTransition::lock($booking->unit_id))->status === UnitStatus::Booked) {
                UnitTransition::apply($unit, UnitStatus::Sold);
            }

            $this->log->handle($booking->lead, ActivityType::Booking, "{$title}: {$booking->unit_label}", $actor, $body);

            return $booking;
        });
    }
}

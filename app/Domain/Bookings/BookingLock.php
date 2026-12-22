<?php

namespace App\Domain\Bookings;

use App\Models\Booking;
use Illuminate\Validation\ValidationException;

final class BookingLock
{
    /** Re-reads the booking for this transaction and refuses a cancelled one. */
    public static function active(Booking $booking): Booking
    {
        $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);

        if (! $booking->isActive()) {
            throw ValidationException::withMessages(['booking' => 'This booking is cancelled, so it can\'t be changed']);
        }

        return $booking;
    }
}

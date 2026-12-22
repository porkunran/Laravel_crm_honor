<?php

namespace App\Events;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** The unit is free again, so matching runs for its project. */
class BookingCancelled implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly Booking $booking, public readonly User $actor) {}
}

<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

class BookingPolicy
{
    public function view(User $actor, Booking $booking): bool
    {
        return $actor->can('view', $booking->lead);
    }

    /** Editing and cancelling arrive with Milestone 3. */
    public function update(User $actor, Booking $booking): bool
    {
        return false;
    }

    public function delete(User $actor, Booking $booking): bool
    {
        return false;
    }
}

<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Booking;
use App\Models\User;

class BookingPolicy
{
    public function viewAny(User $actor): bool
    {
        return true;
    }

    /** Whoever may read the lead, and the CRM team. */
    public function view(User $actor, Booking $booking): bool
    {
        return $this->isCrmTeam($actor) || $actor->can('view', $booking->lead);
    }

    /** Payments, plan, loan, agreement, registration: whoever works the lead, and the CRM team. */
    public function update(User $actor, Booking $booking): bool
    {
        return $this->isCrmTeam($actor) || $actor->can('update', $booking->lead);
    }

    /** Undoing money or a sale is for the manager or an admin. */
    public function cancel(User $actor, Booking $booking): bool
    {
        return $actor->can(PermissionName::ViewTeam->value) && $this->update($actor, $booking);
    }

    /** KYC and other booking files. */
    public function manageDocuments(User $actor, Booking $booking): bool
    {
        return $this->isCrmTeam($actor);
    }

    /** Bookings are cancelled, never deleted. */
    public function delete(User $actor, Booking $booking): bool
    {
        return false;
    }

    private function isCrmTeam(User $actor): bool
    {
        return $actor->can(PermissionName::ManageBookingDocuments->value);
    }
}

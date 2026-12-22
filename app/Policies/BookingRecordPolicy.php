<?php

namespace App\Policies;

use App\Models\BookingApplicant;
use App\Models\Loan;
use App\Models\Payment;
use App\Models\PaymentMilestone;
use App\Models\User;

/** Parts of a booking follow the booking. */
abstract class BookingRecordPolicy
{
    public function view(User $actor, BookingApplicant|Loan|Payment|PaymentMilestone $record): bool
    {
        return $actor->can('view', $record->booking);
    }

    public function update(User $actor, BookingApplicant|Loan|Payment|PaymentMilestone $record): bool
    {
        return $actor->can('update', $record->booking);
    }

    public function delete(User $actor, BookingApplicant|Loan|Payment|PaymentMilestone $record): bool
    {
        return $actor->can('update', $record->booking);
    }
}

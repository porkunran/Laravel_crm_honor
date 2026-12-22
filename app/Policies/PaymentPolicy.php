<?php

namespace App\Policies;

use App\Models\BookingApplicant;
use App\Models\Loan;
use App\Models\Payment;
use App\Models\PaymentMilestone;
use App\Models\User;

/** Money received is never edited. A wrong entry is taken back by a manager, with a reason. */
class PaymentPolicy extends BookingRecordPolicy
{
    public function update(User $actor, BookingApplicant|Loan|Payment|PaymentMilestone $record): bool
    {
        return false;
    }

    public function delete(User $actor, BookingApplicant|Loan|Payment|PaymentMilestone $record): bool
    {
        return $actor->can('cancel', $record->booking);
    }
}

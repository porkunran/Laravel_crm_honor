<?php

namespace App\Actions\Partners;

use App\Enums\CommissionStatus;
use App\Models\Booking;
use App\Models\PartnerCommission;

/** Part of cancelling a booking. A commission already paid keeps its date, which shows it has to be taken back. */
class ReverseCommission
{
    public function handle(Booking $booking): ?PartnerCommission
    {
        $commission = PartnerCommission::query()->lockForUpdate()->firstWhere('booking_id', $booking->id);
        $commission?->update(['status' => CommissionStatus::Reversed, 'reversed_at' => now()]);

        return $commission;
    }
}

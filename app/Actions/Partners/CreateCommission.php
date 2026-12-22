<?php

namespace App\Actions\Partners;

use App\Domain\Partners\CommissionTerms;
use App\Models\Booking;
use App\Models\PartnerCommission;

/** Part of making a booking: if a broker brought the lead, what we owe them is worked out and waits for approval. */
class CreateCommission
{
    public function handle(Booking $booking): ?PartnerCommission
    {
        $partner = $booking->lead->channelPartner;

        if ($partner === null) {
            return null;
        }

        $terms = CommissionTerms::for($partner, $booking->project);

        return PartnerCommission::create([
            'booking_id' => $booking->id, 'channel_partner_id' => $partner->id, 'project_id' => $booking->project_id,
            'commission_type' => $terms->type, 'commission_value' => $terms->type ? $terms->value : null, 'amount' => $terms->amount($booking->agreement_value),
        ]);
    }
}

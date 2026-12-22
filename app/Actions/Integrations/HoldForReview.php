<?php

namespace App\Actions\Integrations;

use App\Enums\EventStatus;
use App\Events\EnquiryNeedsReview;
use App\Models\InboundEvent;

/** Puts an event the CRM can't turn into a lead in front of an admin. */
class HoldForReview
{
    public function handle(InboundEvent $event, string $problem): void
    {
        $event->fill(['status' => EventStatus::Review, 'outcome' => null, 'problem' => mb_substr($problem, 0, 500), 'processed_at' => now()])->save();

        // One alert when the queue starts filling, not one for each of forty emails with a new layout.
        if (InboundEvent::query()->where('status', EventStatus::Review)->count() === 1) {
            event(new EnquiryNeedsReview($event));
        }
    }
}

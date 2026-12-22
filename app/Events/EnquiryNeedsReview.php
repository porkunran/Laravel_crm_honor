<?php

namespace App\Events;

use App\Models\InboundEvent;

/** An event joined the review queue. */
final readonly class EnquiryNeedsReview
{
    public function __construct(public InboundEvent $event) {}
}

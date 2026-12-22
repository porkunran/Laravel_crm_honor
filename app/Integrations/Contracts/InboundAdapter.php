<?php

namespace App\Integrations\Contracts;

use App\Integrations\Exceptions\NeedsReview;
use App\Integrations\Exceptions\NotAnEnquiry;
use App\Integrations\LeadData;
use App\Models\InboundEvent;

/** Turns one source's raw event into LeadData. A new source is a new adapter; nothing after it changes. */
interface InboundAdapter
{
    /**
     * @throws NeedsReview when a person has to look at it
     * @throws NotAnEnquiry when it is kept but makes no lead
     */
    public function parse(InboundEvent $event): LeadData;
}

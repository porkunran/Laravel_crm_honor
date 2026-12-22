<?php

namespace App\Events;

use App\Models\Lead;

/** A customer wrote on WhatsApp about a lead that is already open. */
final readonly class CustomerWrote
{
    public function __construct(public Lead $lead, public string $text) {}
}

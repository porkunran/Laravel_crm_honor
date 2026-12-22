<?php

namespace App\Events;

use App\Models\WhatsAppMessage;

/** WhatsApp could not deliver a message somebody sent. */
final readonly class MessageNotDelivered
{
    public function __construct(public WhatsAppMessage $message) {}
}

<?php

namespace App\Actions\WhatsApp;

use App\Actions\Activities\LogActivity;
use App\Enums\ActivityType;
use App\Events\CustomerWrote;
use App\Models\InboundEvent;
use App\Models\Lead;
use App\Models\WhatsAppMessage;
use Illuminate\Support\Facades\DB;

/** Keeps a customer's message, which also opens the 24 hours for a free reply. The first one is already on the timeline as the enquiry. */
class ReceiveWhatsAppMessage
{
    public function __construct(private readonly LogActivity $log) {}

    public function handle(InboundEvent $event, Lead $lead, string $text, bool $isFirst): void
    {
        DB::transaction(function () use ($event, $lead, $text, $isFirst) {
            // Dated when they wrote, not when we read it: that is when WhatsApp's 24 hours began.
            $message = new WhatsAppMessage(['customer_id' => $lead->customer_id, 'lead_id' => $lead->id, 'direction' => WhatsAppMessage::IN, 'external_id' => $event->external_id, 'body' => $text, 'status' => 'received']);
            $message->created_at = $event->received_at;
            $message->save();

            if (! $isFirst) {
                $this->log->handle($lead, ActivityType::WhatsApp, 'WhatsApp message from customer', null, $text);
                event(new CustomerWrote($lead, $text));
            }
        });
    }
}

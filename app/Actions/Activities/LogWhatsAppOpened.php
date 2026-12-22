<?php

namespace App\Actions\Activities;

use App\Actions\Leads\MarkContacted;
use App\Domain\Leads\LeadLock;
use App\Enums\ActivityType;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Click-to-chat: WhatsApp opens with the text ready and the person presses Send there, so "opened" is all we know. */
class LogWhatsAppOpened
{
    public function __construct(private readonly LogActivity $log, private readonly MarkContacted $markContacted) {}

    /** @return string the link that opens WhatsApp */
    public function handle(Lead $lead, string $message, User $actor): string
    {
        return DB::transaction(function () use ($lead, $message, $actor) {
            $lead = LeadLock::open($lead);

            $this->log->handle($lead, ActivityType::WhatsApp, 'WhatsApp opened', $actor, $message);
            $this->markContacted->handle($lead, $actor);

            return 'https://wa.me/'.ltrim($lead->customer->primary_phone, '+').'?text='.rawurlencode($message);
        });
    }
}

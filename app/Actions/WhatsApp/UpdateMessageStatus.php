<?php

namespace App\Actions\WhatsApp;

use App\Actions\Activities\LogActivity;
use App\Enums\ActivityType;
use App\Events\MessageNotDelivered;
use App\Models\WhatsAppMessage;
use Illuminate\Support\Facades\DB;

/** WhatsApp says what became of a message: sent, delivered, read or failed. Late news never moves it backwards. */
class UpdateMessageStatus
{
    private const ORDER = ['sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4];

    public function __construct(private readonly LogActivity $log) {}

    public function handle(string $externalId, string $status, ?string $problem): void
    {
        if (! isset(self::ORDER[$status])) {
            return;
        }

        DB::transaction(function () use ($externalId, $status, $problem) {
            $message = WhatsAppMessage::query()->where('external_id', $externalId)->where('direction', WhatsAppMessage::OUT)->lockForUpdate()->first();

            if (! $message || self::ORDER[$status] <= (self::ORDER[$message->status] ?? 0)) {
                return;
            }

            $message->update(['status' => $status, 'problem' => $status === 'failed' ? mb_substr($problem ?: 'WhatsApp gave no reason', 0, 500) : null]);

            if ($status === 'failed' && $message->customer_id && $message->lead) {
                $this->log->handle($message->lead, ActivityType::WhatsApp, 'WhatsApp message not delivered', null, $message->problem);
                event(new MessageNotDelivered($message));
            }
        });
    }
}

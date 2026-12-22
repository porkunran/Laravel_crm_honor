<?php

namespace App\Actions\Integrations;

use App\Enums\EventStatus;
use App\Integrations\Pipeline\IngestInboundEvent;
use App\Models\InboundEvent;
use App\Models\Integration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Step one for every source: keep the raw event, then let the queue work on it. A repeated ID is dropped. */
class ReceiveInboundEvent
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  string|null  $leaveOut  why this is kept under Ignored instead of becoming a lead
     */
    public function handle(Integration $integration, string $externalId, array $payload, ?CarbonImmutable $receivedAt = null, ?string $title = null, ?string $leaveOut = null): InboundEvent
    {
        $event = DB::transaction(function () use ($integration, $externalId, $payload, $receivedAt, $title, $leaveOut) {
            $event = InboundEvent::withTrashed()->createOrFirst(
                ['integration_id' => $integration->id, 'external_id' => $externalId],
                ['payload' => $payload, 'status' => $leaveOut ? EventStatus::Ignored : EventStatus::Received, 'problem' => $leaveOut, 'processed_at' => $leaveOut ? now() : null, 'title' => $title ? mb_substr($title, 0, 200) : null, 'received_at' => $receivedAt ?? now()],
            );

            if ($event->wasRecentlyCreated) {
                $integration->update(['last_event_at' => now()]);
            }

            return $event;
        });

        if ($event->wasRecentlyCreated && ! $leaveOut) {
            IngestInboundEvent::dispatch($event->id);
        }

        return $event;
    }
}

<?php

namespace App\Integrations\Pipeline;

use App\Actions\Integrations\HoldForReview;
use App\Actions\Integrations\RecordIntegrationProblem;
use App\Enums\EventOutcome;
use App\Enums\EventStatus;
use App\Integrations\AdapterRegistry;
use App\Integrations\Exceptions\MetaError;
use App\Integrations\Exceptions\NeedsReview;
use App\Integrations\Exceptions\NotAnEnquiry;
use App\Integrations\Exceptions\TestEvent;
use App\Models\InboundEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Works one stored event through the pipeline: parse → normalize → match customer → create or attach
 * the lead → assign → notify. Whatever goes wrong, the event ends up done, ignored or in the review queue.
 */
class IngestInboundEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 50;

    public function __construct(public readonly int $eventId) {}

    /** @return list<int> seconds between tries when a service does not answer */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(AdapterRegistry $adapters, RecordEnquiry $record, HoldForReview $hold, RecordIntegrationProblem $problems): void
    {
        $event = InboundEvent::query()->with('integration')->findOrFail($this->eventId);

        if ($event->status !== EventStatus::Received) {
            return;
        }

        $event->increment('attempts');

        try {
            $data = $adapters->for($event->integration->kind)->parse($event);

            DB::transaction(function () use ($event, $data, $record) {
                // Two workers may hold the same event; only the first still finds it waiting.
                if (InboundEvent::query()->lockForUpdate()->findOrFail($event->id)->status !== EventStatus::Received) {
                    return;
                }

                [$lead, $outcome] = $record->handle($event, $data);
                $event->fill(['status' => EventStatus::Processed, 'outcome' => $outcome, 'problem' => null, 'lead_id' => $lead->id, 'source_key' => $data->sourceKey, 'form_name' => $data->formName ? mb_substr($data->formName, 0, 150) : null, 'title' => mb_substr($lead->customer->name, 0, 200), 'processed_at' => now()])->save();
            }, 3);

            $problems->clear($event->integration);
        } catch (NotAnEnquiry $exception) {
            $isTest = $exception instanceof TestEvent;
            $event->fill(['status' => $isTest ? EventStatus::Processed : EventStatus::Ignored, 'outcome' => $isTest ? EventOutcome::Test : null, 'problem' => $exception->getMessage(), 'processed_at' => now()])->save();
        } catch (NeedsReview $exception) {
            $hold->handle($event, $exception->getMessage());
        } catch (ValidationException $exception) {
            $hold->handle($event, $exception->getMessage());
        } catch (MetaError $exception) {
            if ($exception->isTemporary) {
                throw $exception;
            }

            $problems->handle($event->integration, $exception->getMessage());
            $hold->handle($event, $exception->getMessage());
        }
    }

    public function failed(?Throwable $exception): void
    {
        $event = InboundEvent::query()->with('integration')->find($this->eventId);

        if ($event?->status === EventStatus::Received) {
            $reason = $exception instanceof MetaError ? $exception->getMessage() : 'Something went wrong on our side while reading this. Try it again, or add the lead here.';
            app(HoldForReview::class)->handle($event, $reason);
        }
    }
}

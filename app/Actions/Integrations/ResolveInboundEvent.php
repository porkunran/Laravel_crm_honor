<?php

namespace App\Actions\Integrations;

use App\Actions\Leads\CreateLead;
use App\Enums\EventOutcome;
use App\Enums\EventStatus;
use App\Integrations\Pipeline\IngestInboundEvent;
use App\Models\InboundEvent;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What an admin does with an event in the review queue: save it as a lead, read it again, or leave it out. */
class ResolveInboundEvent
{
    public function __construct(private readonly CreateLead $createLead) {}

    /** @param  array{name: string, mobile: string, email?: string|null, source_id: int, project_id?: int|null, message?: string|null}  $data */
    public function saveAsLead(InboundEvent $event, array $data, User $actor): Lead
    {
        return DB::transaction(function () use ($event, $data, $actor) {
            $event = $this->waiting($event);
            $lead = $this->createLead->handle($data + ['form_name' => $event->form_name], null, $actor);

            $event->update([
                'status' => EventStatus::Processed, 'problem' => null, 'lead_id' => $lead->id, 'title' => $lead->customer->name, 'resolved_by' => $actor->id, 'processed_at' => now(),
                'outcome' => match (true) {
                    ! $lead->wasRecentlyCreated => EventOutcome::AddedToLead,
                    $lead->previous_lead_id !== null => EventOutcome::ReturningCustomer,
                    default => EventOutcome::NewLead,
                },
            ]);

            return $lead;
        });
    }

    /** After fixing the cause: a new project name, a new access token, a form switched on. */
    public function tryAgain(InboundEvent $event): void
    {
        DB::transaction(function () use ($event) {
            $event = $this->waiting($event);

            if ($event->payload === null) {
                throw ValidationException::withMessages(['event' => 'The original content is no longer kept, so it can\'t be read again']);
            }

            $event->update(['status' => EventStatus::Received, 'problem' => null, 'attempts' => 0]);
        });

        IngestInboundEvent::dispatch($event->id);
    }

    public function ignore(InboundEvent $event, User $actor): void
    {
        DB::transaction(function () use ($event, $actor) {
            $this->waiting($event)->update(['status' => EventStatus::Ignored, 'problem' => "Left out by {$actor->name}", 'resolved_by' => $actor->id, 'processed_at' => now()]);
        });
    }

    private function waiting(InboundEvent $event): InboundEvent
    {
        $event = InboundEvent::query()->lockForUpdate()->findOrFail($event->id);

        if (! in_array($event->status, [EventStatus::Review, EventStatus::Ignored], true)) {
            throw ValidationException::withMessages(['event' => 'Somebody has already dealt with this one']);
        }

        return $event;
    }
}

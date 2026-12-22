<?php

namespace App\Listeners;

use App\Enums\AlertKind;
use App\Enums\ImportKind;
use App\Enums\ImportRowStatus;
use App\Enums\RoleName;
use App\Events\CustomerWrote;
use App\Events\EnquiryNeedsReview;
use App\Events\ImportFinished;
use App\Events\IntegrationFailed;
use App\Events\MessageNotDelivered;
use App\Models\Lead;
use App\Models\User;
use App\Notifications\LeadAlert;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/** Alerts about leads that arrive by themselves, WhatsApp and imports. */
class SendIntakeAlerts
{
    public function review(EnquiryNeedsReview $event): void
    {
        $this->admins(AlertKind::EnquiryReview, 'An enquiry needs review', "{$event->event->integration->kind->label()} · {$event->event->problem}", 'review');
    }

    public function failed(IntegrationFailed $event): void
    {
        $this->admins(AlertKind::IntegrationProblem, "{$event->integration->kind->label()} stopped working", $event->problem);
    }

    public function wrote(CustomerWrote $event): void
    {
        $event->lead->owner?->notify(new LeadAlert(AlertKind::CustomerMessage, "{$event->lead->customer->name} wrote on WhatsApp", Str::limit($event->text, 150), route('leads.show', $event->lead, absolute: false)));
    }

    public function notDelivered(MessageNotDelivered $event): void
    {
        $lead = $event->message->lead;
        $customer = $lead->customer ?? $event->message->customer;

        // A message about a matching project belongs to the customer, without a lead.
        if ($customer) {
            $event->message->user?->notify(new LeadAlert(AlertKind::MessageFailed, "WhatsApp not delivered: {$customer->name}", "{$event->message->problem}. Call them instead.", $lead ? route('leads.show', $lead, absolute: false) : route('customers.show', $customer, absolute: false)));
        }
    }

    public function imported(ImportFinished $event): void
    {
        $import = $event->import;
        $counts = $import->counts();
        $parts = [];

        foreach (ImportRowStatus::cases() as $status) {
            if ($counts[$status->value] ?? 0) {
                $parts[] = $counts[$status->value].' '.mb_strtolower($status->label());
            }
        }

        $import->user->notify(new LeadAlert(AlertKind::ImportDone, "Import finished: {$import->original_name}", implode(', ', $parts) ?: 'No rows', route('imports.show', $import, absolute: false)));

        // New enquiries have already been alerted one by one.
        if ($import->kind !== ImportKind::Leads || $import->starts_timer) {
            return;
        }

        // One alert for each executive, however many of the rows are theirs.
        $owners = Lead::query()->whereIn('id', $import->rows()->where('status', ImportRowStatus::Imported)->select('record_id'))->whereNotNull('owner_id')
            ->toBase()->selectRaw('owner_id, count(*) as total')->groupBy('owner_id')->pluck('total', 'owner_id');

        foreach (User::query()->whereIn('id', $owners->keys())->whereKeyNot($import->user_id)->get() as $owner) {
            $total = (int) $owners[$owner->id];
            $owner->notify(new LeadAlert(AlertKind::LeadsImported, "{$total} imported ".Str::plural('lead', $total).' for you', "From {$import->original_name}, by {$import->user->name}", route('leads.index', ['show' => 'new'], absolute: false)));
        }
    }

    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return [
            EnquiryNeedsReview::class => 'review',
            IntegrationFailed::class => 'failed',
            CustomerWrote::class => 'wrote',
            MessageNotDelivered::class => 'notDelivered',
            ImportFinished::class => 'imported',
        ];
    }

    private function admins(AlertKind $kind, string $title, string $body, ?string $anchor = null): void
    {
        Notification::send(User::query()->role(RoleName::Admin->value)->where('is_active', true)->get(), new LeadAlert($kind, $title, $body, route('settings.integrations', absolute: false).($anchor ? "#{$anchor}" : '')));
    }
}

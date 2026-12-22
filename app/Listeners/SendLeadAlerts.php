<?php

namespace App\Listeners;

use App\Actions\FollowUps\RescheduleFollowUp;
use App\Domain\Leads\ManagerResolver;
use App\Domain\Support\Money;
use App\Enums\AlertKind;
use App\Enums\SystemStage;
use App\Events\EnquiryRepeated;
use App\Events\FollowUpMoved;
use App\Events\LeadAssigned;
use App\Events\LeadClosed;
use App\Events\LeadsReassigned;
use App\Events\ManagerReviewNeeded;
use App\Models\Lead;
use App\Models\User;
use App\Notifications\LeadAlert;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/** Turns what happens to leads into alerts. Nobody is alerted about their own click. */
class SendLeadAlerts
{
    public function __construct(private readonly ManagerResolver $managers) {}

    public function assigned(LeadAssigned $event): void
    {
        if ($event->inBulk) {
            return;
        }

        $lead = $event->lead;

        if ($event->to === null) {
            Notification::send($this->managers->all(), $this->alert(AlertKind::Unassigned, $lead, "No owner: {$lead->customer->name}", 'Nobody is available to take new leads. Choose an owner.'));
        } elseif (! $event->to->is($event->actor)) {
            $event->to->notify($event->from
                ? $this->alert(AlertKind::Reassigned, $lead, "Lead given to you: {$lead->customer->name}", "Was with {$event->from->name}")
                : $this->alert(AlertKind::NewLead, $lead, "New lead: {$lead->customer->name}", $lead->requirement?->summary() ?: 'No details yet'));
        }
    }

    public function reassigned(LeadsReassigned $event): void
    {
        $leads = $event->leads.' '.Str::plural('lead', $event->leads);
        $customers = $event->customers.' '.Str::plural('customer', $event->customers);

        $this->tell($event->to, $event->actor, new LeadAlert(
            AlertKind::Reassigned,
            'Given to you: '.($event->leads ? $leads : $customers),
            "{$leads} and {$customers}".($event->from ? ", were with {$event->from->name}" : '')." · moved by {$event->actor->name}",
            route($event->leads ? 'leads.index' : 'customers.index', absolute: false),
        ));
    }

    public function repeated(EnquiryRepeated $event): void
    {
        if ($event->lead->owner && ! $event->lead->owner->is($event->actor)) {
            $event->lead->owner->notify($this->alert(AlertKind::ReEnquiry, $event->lead, "{$event->lead->customer->name} enquired again", 'Added to the lead they already have.'));
        }
    }

    public function moved(FollowUpMoved $event): void
    {
        $followUp = $event->followUp;

        if ($followUp->move_count === RescheduleFollowUp::TELL_MANAGER_AT) {
            $person = $followUp->assignee->name ?? 'nobody';
            $this->tell($this->managers->for($followUp->assignee), $event->actor, $this->alert(AlertKind::MovedOften, $followUp->lead, "Moved 3 times: {$followUp->customer->name}", "{$followUp->title} · with {$person}"));
        }
    }

    public function review(ManagerReviewNeeded $event): void
    {
        $this->tell($event->manager, null, $this->alert(AlertKind::ManagerReview, $event->lead, "Review needed: {$event->lead->customer->name}", "{$event->lead->missed_calls} calls not answered. Decide the next step."));
    }

    public function closed(LeadClosed $event): void
    {
        if ($event->outcome === SystemStage::Won && $booking = $event->lead->booking()->first()) {
            $this->tell($this->managers->for($event->lead->owner), $event->actor, $this->alert(AlertKind::Booking, $event->lead, "Booking recorded: {$event->lead->customer->name}", "{$booking->unit_label} · ".Money::short($booking->agreement_value)));
        }
    }

    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return [
            LeadAssigned::class => 'assigned',
            LeadsReassigned::class => 'reassigned',
            EnquiryRepeated::class => 'repeated',
            FollowUpMoved::class => 'moved',
            ManagerReviewNeeded::class => 'review',
            LeadClosed::class => 'closed',
        ];
    }

    private function tell(?User $person, ?User $actor, LeadAlert $alert): void
    {
        if ($person && ! $person->is($actor)) {
            $person->notify($alert);
        }
    }

    private function alert(AlertKind $kind, Lead $lead, string $title, string $body): LeadAlert
    {
        return new LeadAlert($kind, $title, "{$body} · {$lead->projectName()} · {$lead->code}", route('leads.show', $lead, absolute: false));
    }
}

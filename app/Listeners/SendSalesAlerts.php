<?php

namespace App\Listeners;

use App\Domain\Leads\ManagerResolver;
use App\Domain\Support\Money;
use App\Enums\AlertKind;
use App\Events\BookingCancelled;
use App\Events\PartnerClaimRaised;
use App\Events\UnitBlockEnded;
use App\Events\VisitChanged;
use App\Mail\VisitMessage;
use App\Models\User;
use App\Notifications\LeadAlert;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Mail;

/** Tells people about visits, units, bookings and brokers. Nobody is alerted about their own click. */
class SendSalesAlerts
{
    public function __construct(private readonly ManagerResolver $managers) {}

    /** The customer's confirmation. WhatsApp joins in with Milestone 4; until then the executive sends it with one tap. */
    public function visitChanged(VisitChanged $event): void
    {
        $visit = $event->visit->refresh(); // pickup and visitors are added after the visit is planned
        $customer = $visit->customer;

        if ($customer->email && $customer->do_not_contact_at === null) {
            Mail::to($customer->email)->queue(new VisitMessage($visit, $event->what));
        }
    }

    public function blockEnded(UnitBlockEnded $event): void
    {
        $lead = $event->lead;

        $lead?->owner?->notify(new LeadAlert(AlertKind::BlockEnded, "Unit {$event->unit->number} is free again", "It was held for {$lead->customer->name} and the time ran out · {$lead->projectName()} · {$lead->code}", route('leads.show', $lead, absolute: false)));
    }

    public function bookingCancelled(BookingCancelled $event): void
    {
        $booking = $event->booking;
        $owner = $booking->lead->owner;

        foreach (collect([$owner, $this->managers->for($owner)])->filter()->unique('id') as $person) {
            $this->tell($person, $event->actor, new LeadAlert(AlertKind::BookingCancelled, "Booking cancelled: {$booking->customer->name}", "{$booking->project->name}, {$booking->unit_label} · ".Money::short($booking->agreement_value)." · {$booking->cancel_reason}", route('bookings.show', $booking, absolute: false)));
        }
    }

    public function claimRaised(PartnerClaimRaised $event): void
    {
        $lead = $event->claim->lead;

        $this->tell($this->managers->for($lead->owner), $event->actor, new LeadAlert(AlertKind::PartnerClaim, "Broker claim to decide: {$lead->customer->name}", "{$event->claim->partner->name} says they brought this customer, who already had a lead · {$lead->projectName()} · {$lead->code}", route('leads.show', $lead, absolute: false)));
    }

    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return [
            VisitChanged::class => 'visitChanged',
            UnitBlockEnded::class => 'blockEnded',
            BookingCancelled::class => 'bookingCancelled',
            PartnerClaimRaised::class => 'claimRaised',
        ];
    }

    private function tell(?User $person, ?User $actor, LeadAlert $alert): void
    {
        if ($person && ! $person->is($actor)) {
            $person->notify($alert);
        }
    }
}

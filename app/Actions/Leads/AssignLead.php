<?php

namespace App\Actions\Leads;

use App\Actions\Activities\LogActivity;
use App\Domain\Leads\Assignment;
use App\Domain\Leads\AssignmentResolver;
use App\Domain\Leads\LeadLock;
use App\Enums\ActivityType;
use App\Enums\AssignmentRule;
use App\Events\LeadAssigned;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Gives a lead its owner: a chosen person, or by the rules (customer's owner → project team → round-robin). */
class AssignLead
{
    public function __construct(private readonly AssignmentResolver $resolver, private readonly LogActivity $log) {}

    /** @param  bool  $inBulk  part of a bigger move, which sends the new owner one alert for all of it */
    public function handle(Lead $lead, ?User $to, ?User $actor, bool $inBulk = false): Lead
    {
        if ($to && ! $to->is_active) {
            throw ValidationException::withMessages(['owner_id' => "{$to->name} no longer uses the CRM. Choose someone else."]);
        }

        return DB::transaction(function () use ($lead, $to, $actor, $inBulk) {
            $lead = LeadLock::open($lead);
            $from = $lead->owner;
            $assignment = $to ? new Assignment($to, AssignmentRule::ByHand) : $this->resolver->resolve($lead->customer, $lead->project);
            $to = $assignment->user;

            if ($from && $from->is($to)) {
                return $lead;
            }

            $lead->update(['owner_id' => $to?->id]);
            $lead->setRelation('owner', $to);
            $to?->forceFill(['last_assigned_at' => now()])->saveQuietly();

            // The manager keeps a review they were given; everything else moves with the lead.
            $next = $lead->nextFollowUp()->first();

            if ($next && $next->assigned_to === $from?->id) {
                $next->update(['assigned_to' => $to?->id]);
                $lead->nextVisit()->update(['assigned_to' => $to?->id]);
            }

            $customer = $lead->customer;

            if ($to && ($customer->owner_id === null || ($customer->owner_id === $from?->id && ! $customer->leads()->open()->where('owner_id', $from->id)->exists()))) {
                $customer->update(['owner_id' => $to->id]);
            }

            LeadAssignment::create(['lead_id' => $lead->id, 'from_user_id' => $from?->id, 'to_user_id' => $to?->id, 'assigned_by' => $actor?->id, 'rule' => $assignment->rule]);

            // By the rules it is the CRM's doing, even when a person pressed Save.
            $this->log->handle($lead, ActivityType::Assignment, $to ? "Assigned to {$to->name}" : 'Waiting for an owner', $assignment->rule === AssignmentRule::ByHand ? $actor : null,
                ucfirst($assignment->rule->label()).($from ? " · was {$from->name}" : ''));

            if ($from) {
                activity('leads')->performedOn($lead)->causedBy($actor)->event('reassigned')
                    ->withProperties(['old' => ['owner' => $from->name], 'attributes' => ['owner' => $to->name ?? null]])->log("Reassigned {$lead->code}");
            }

            event(new LeadAssigned($lead, $from, $to, $actor, $inBulk));

            return $lead;
        });
    }
}

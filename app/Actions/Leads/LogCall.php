<?php

namespace App\Actions\Leads;

use App\Actions\Activities\LogActivity;
use App\Actions\FollowUps\SetNextAction;
use App\Actions\Partners\ClaimLeadForPartner;
use App\Domain\Leads\LeadLock;
use App\Domain\Leads\ManagerResolver;
use App\Domain\Leads\NextStep;
use App\Domain\Leads\RetrySchedule;
use App\Domain\Support\MasterData;
use App\Domain\Support\WorkingHours;
use App\Enums\ActivityType;
use App\Enums\FollowUpStatus;
use App\Enums\FollowUpType;
use App\Enums\SystemStage;
use App\Events\ManagerReviewNeeded;
use App\Models\ChannelPartner;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\MasterDataOption;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Records a call. The outcome sets the stage, the call status and the next action. */
class LogCall
{
    public function __construct(
        private readonly LogActivity $log,
        private readonly MarkContacted $markContacted,
        private readonly SetNextAction $setNextAction,
        private readonly ChangeStage $changeStage,
        private readonly CloseLead $closeLead,
        private readonly RetrySchedule $retries,
        private readonly ManagerResolver $managers,
        private readonly WorkingHours $hours,
        private readonly MasterData $masterData,
        private readonly ClaimLeadForPartner $claimForPartner,
    ) {}

    /**
     * @param  NextStep|null  $next  needed unless the outcome decides it (RNR) or closes the lead
     * @param  bool  $keepCurrent  leave the next action that is already planned, such as a visit
     * @param  ChannelPartner|null  $broker  who brought the customer, asked for while a broker lead has no name
     */
    public function handle(Lead $lead, MasterDataOption $outcome, User $actor, ?string $note = null, ?NextStep $next = null, bool $keepCurrent = false, ?int $lostReasonId = null, ?ChannelPartner $broker = null): Lead
    {
        return DB::transaction(function () use ($lead, $outcome, $actor, $note, $next, $keepCurrent, $lostReasonId, $broker) {
            if ($broker) {
                $this->claimForPartner->handle($lead, $broker, $actor);
            }

            $lead = LeadLock::open($lead);
            $key = (string) $outcome->system_key;

            $this->log->handle($lead, ActivityType::Call, 'Call', $actor, $note, $outcome->label, ['outcome' => $key]);
            $this->markContacted->handle($lead, $actor);

            match ($key) {
                'call_outcome.rnr' => $this->notAnswered($lead, $actor),
                'call_outcome.wrong_number' => $this->closeLead->handle($lead, SystemStage::Disqualified, ['reason_id' => $this->masterData->option('disqualify_reason.invalid_contact')->id], $actor),
                'call_outcome.not_interested' => $this->closeLead->handle($lead, SystemStage::Lost, ['reason_id' => $lostReasonId ?? $this->masterData->option('lost_reason.not_interested')->id], $actor),
                'call_outcome.visit_fixed' => $this->visitFixed($lead, $next, $actor),
                'call_outcome.future_prospect' => $this->answered($lead, 'call_status.future_prospect', new NextStep(FollowUpType::Call, $this->required($next)->dueAt, 'Check if they are ready to buy'), $actor),
                'call_outcome.callback' => $this->answered($lead, 'call_status.callback', $this->keepOrRequire($lead, $next, $keepCurrent), $actor),
                default => $this->answered($lead, null, $this->keepOrRequire($lead, $next, $keepCurrent), $actor),
            };

            return $lead->refresh();
        });
    }

    private function answered(Lead $lead, ?string $status, ?NextStep $next, User $actor): void
    {
        $lead->update(['missed_calls' => 0, 'call_status_id' => $status ? $this->masterData->option($status)->id : null]);

        if ($next) {
            $this->plan($lead, $next, $actor);
        }
    }

    private function visitFixed(Lead $lead, ?NextStep $next, User $actor): void
    {
        $at = $next->dueAt ?? throw ValidationException::withMessages(['next_date' => 'Choose the date and time of the visit']);

        $lead->update(['missed_calls' => 0, 'call_status_id' => null]);

        // A lead already past this stage (a second visit) stays where it is.
        if (in_array($lead->stage->system_meaning, [SystemStage::VisitDone, SystemStage::Negotiation], true)) {
            $this->plan($lead, new NextStep(FollowUpType::Visit, $at, 'Second site visit'), $actor);
        } else {
            $this->changeStage->handle($lead, $this->masterData->option('stage.visit_scheduled'), $actor, visitAt: $at);
        }
    }

    private function notAnswered(Lead $lead, User $actor): void
    {
        $missed = min($lead->missed_calls + 1, 99);
        $retryAt = $this->retries->after($missed, CarbonImmutable::now());

        $lead->update(['missed_calls' => $missed, 'call_status_id' => $this->masterData->option($retryAt ? 'call_status.rnr' : 'call_status.not_responding')->id]);

        // An agreed visit still stands when a confirmation call isn't answered.
        if ($this->hasVisitAhead($lead->nextFollowUp()->first())) {
            return;
        }

        if ($retryAt) {
            $this->plan($lead, new NextStep(FollowUpType::Call, $retryAt, "Try again (missed {$missed} ".($missed === 1 ? 'call' : 'calls').')'), $actor);

            return;
        }

        $manager = $this->managers->for($lead->owner);
        $review = new NextStep(FollowUpType::ManagerReview, $this->hours->clamp(CarbonImmutable::now()->addHour()), "Manager review: {$missed} calls not answered");

        $this->setNextAction->handle($lead, $review, $actor, $manager, finishAs: $this->replacing($lead));
        event(new ManagerReviewNeeded($lead, $manager));
    }

    private function plan(Lead $lead, NextStep $next, User $actor): void
    {
        $this->setNextAction->handle($lead, $next, $actor, finishAs: $this->replacing($lead));
    }

    /** A visit that gets replaced by a call did not happen, so it isn't "done". */
    private function replacing(Lead $lead): FollowUpStatus
    {
        return $lead->nextFollowUp()->first()?->type === FollowUpType::Visit ? FollowUpStatus::Cancelled : FollowUpStatus::Done;
    }

    private function keepOrRequire(Lead $lead, ?NextStep $next, bool $keepCurrent): ?NextStep
    {
        if ($keepCurrent && $lead->nextFollowUp()->first()?->due_at->isFuture()) {
            return null;
        }

        return $this->required($next);
    }

    private function required(?NextStep $next): NextStep
    {
        return $next ?? throw ValidationException::withMessages(['next_choice' => 'Choose when to follow up next']);
    }

    private function hasVisitAhead(?FollowUp $followUp): bool
    {
        return $followUp?->type === FollowUpType::Visit && $followUp->due_at->isFuture();
    }
}

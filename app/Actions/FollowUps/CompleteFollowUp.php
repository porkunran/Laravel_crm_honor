<?php

namespace App\Actions\FollowUps;

use App\Actions\Leads\CloseLead;
use App\Actions\Visits\TrackVisit;
use App\Domain\Leads\LeadLock;
use App\Domain\Leads\NextStep;
use App\Enums\FollowUpStatus;
use App\Enums\FollowUpType;
use App\Enums\SystemStage;
use App\Models\FollowUp;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Marks a follow-up done. The lead must get its next action, or be closed with a reason, in the same step. */
class CompleteFollowUp
{
    public function __construct(
        private readonly SetNextAction $setNextAction,
        private readonly CloseLead $closeLead,
        private readonly FinishFollowUp $finish,
        private readonly TrackVisit $visits,
    ) {}

    /** @param  array{outcome: SystemStage, reason_id?: int|null, note?: string|null}|null  $close */
    public function handle(FollowUp $followUp, User $actor, ?string $note = null, ?NextStep $next = null, ?array $close = null): void
    {
        if (($next === null) === ($close === null)) {
            throw ValidationException::withMessages(['next_choice' => 'Choose the next step, or close the lead with a reason']);
        }

        DB::transaction(function () use ($followUp, $actor, $note, $next, $close) {
            $lead = LeadLock::open($followUp->lead);
            $followUp = FollowUp::query()->lockForUpdate()->findOrFail($followUp->id);

            if ($followUp->status !== FollowUpStatus::Open) {
                throw ValidationException::withMessages(['next_choice' => 'Someone already finished this follow-up. Refresh the page.']);
            }

            if ($followUp->type === FollowUpType::Visit && $this->visits->openFor($lead)) {
                throw ValidationException::withMessages(['next_choice' => 'Save the visit feedback to finish a visit']);
            }

            if ($next) {
                $this->setNextAction->handle($lead, $next, $actor, outcome: $note);
            } else {
                $this->finish->handle($followUp, FollowUpStatus::Done, $actor, $note);
                $this->closeLead->handle($lead, $close['outcome'], $close, $actor);
            }
        });
    }
}

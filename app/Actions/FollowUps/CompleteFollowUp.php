<?php

namespace App\Actions\FollowUps;

use App\Actions\Leads\ChangeStage;
use App\Actions\Leads\CloseLead;
use App\Domain\Leads\LeadLock;
use App\Domain\Leads\NextStep;
use App\Domain\Support\MasterData;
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
        private readonly ChangeStage $changeStage,
        private readonly FinishFollowUp $finish,
        private readonly MasterData $masterData,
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

            // A visit that took place moves an earlier-stage lead on to "Visit done".
            if ($followUp->type === FollowUpType::Visit && in_array($lead->stage->system_meaning, [SystemStage::New, SystemStage::Contacted, SystemStage::Qualified, SystemStage::VisitScheduled], true)) {
                $lead = $this->changeStage->handle($lead, $this->masterData->option('stage.visit_done'), $actor);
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

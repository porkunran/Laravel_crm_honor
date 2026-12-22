<?php

namespace App\Actions\Leads;

use App\Actions\FollowUps\SetNextAction;
use App\Domain\Leads\LeadLock;
use App\Domain\Leads\NextStep;
use App\Enums\FollowUpType;
use App\Enums\SystemStage;
use App\Models\Lead;
use App\Models\MasterDataOption;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Moves a lead between open stages, forwards or back. Closing goes through CloseLead, which asks for the reason. */
class ChangeStage
{
    public function __construct(private readonly MoveToStage $move, private readonly SetNextAction $setNextAction) {}

    public function handle(Lead $lead, MasterDataOption $stage, User $actor, ?string $note = null, ?CarbonImmutable $visitAt = null): Lead
    {
        return DB::transaction(function () use ($lead, $stage, $actor, $note, $visitAt) {
            $lead = LeadLock::open($lead);

            if (! $stage->system_meaning?->isOpen()) {
                throw ValidationException::withMessages(['stage' => 'Close the lead as Won, Lost or Disqualified to finish it.']);
            }

            $current = $lead->nextFollowUp;

            if ($stage->system_meaning === SystemStage::VisitScheduled && $visitAt === null && $current?->type !== FollowUpType::Visit) {
                throw ValidationException::withMessages(['visit_date' => 'Choose the date and time of the visit']);
            }

            if ($stage->id !== $lead->stage_id) {
                // Someone has clearly spoken to the customer once the lead moves past New.
                $contacted = $stage->system_meaning !== SystemStage::New && $lead->first_contacted_at === null ? ['first_contacted_at' => now()] : [];

                $this->move->handle($lead, $stage, $actor, $note, $contacted);
            }

            if ($visitAt) {
                $this->setNextAction->handle($lead, new NextStep(FollowUpType::Visit, $visitAt), $actor);
            }

            return $lead;
        });
    }
}

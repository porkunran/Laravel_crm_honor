<?php

namespace App\Actions\FollowUps;

use App\Actions\Activities\LogActivity;
use App\Actions\Visits\TrackVisit;
use App\Domain\Leads\NextStep;
use App\Domain\Support\DateText;
use App\Enums\ActivityType;
use App\Enums\FollowUpStatus;
use App\Enums\FollowUpType;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Gives the lead its one next action, closing the one it replaces. */
class SetNextAction
{
    public function __construct(private readonly FinishFollowUp $finish, private readonly LogActivity $log, private readonly TrackVisit $visits) {}

    public function handle(Lead $lead, NextStep $step, ?User $actor, ?User $assignee = null, ?string $outcome = null, FollowUpStatus $finishAs = FollowUpStatus::Done): FollowUp
    {
        if ($step->dueAt->lt(now()->subMinute())) {
            throw ValidationException::withMessages(['next_date' => 'Pick a time from now on']);
        }

        return DB::transaction(function () use ($lead, $step, $actor, $assignee, $outcome, $finishAs) {
            $current = $lead->nextFollowUp()->first();

            // A new time for a visit that is still open moves that visit; it isn't a second one.
            if ($step->type === FollowUpType::Visit && $current?->type === FollowUpType::Visit && $this->visits->openFor($lead)) {
                $finishAs = FollowUpStatus::Moved;
            }

            if ($current && $actor) {
                $this->finish->handle($current, $finishAs, $actor, $outcome);
            }

            $followUp = FollowUp::create([
                'lead_id' => $lead->id,
                'customer_id' => $lead->customer_id,
                'assigned_to' => $assignee->id ?? $lead->owner_id,
                'created_by' => $actor?->id,
                'previous_id' => $current?->id,
                'type' => $step->type,
                'title' => $step->title,
                'due_at' => $step->dueAt,
                'move_count' => $finishAs === FollowUpStatus::Moved ? ($current->move_count ?? 0) + 1 : 0,
            ]);

            $lead->unsetRelation('nextFollowUp');

            if ($step->type === FollowUpType::Visit) {
                $this->visits->planned($lead, $followUp);
            }

            $this->log->handle($lead, ActivityType::FollowUp, "Next: {$step->title}", $actor, null, DateText::moment($step->dueAt),
                ['due_at' => $step->dueAt->toIso8601String(), 'review' => $step->type === FollowUpType::ManagerReview]);

            return $followUp;
        });
    }
}

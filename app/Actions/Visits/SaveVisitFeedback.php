<?php

namespace App\Actions\Visits;

use App\Actions\Activities\LogActivity;
use App\Actions\FollowUps\SetNextAction;
use App\Actions\Leads\ChangeStage;
use App\Actions\Leads\CloseLead;
use App\Domain\Leads\NextStep;
use App\Domain\Support\MasterData;
use App\Domain\Visits\VisitLock;
use App\Enums\ActivityType;
use App\Enums\FollowUpType;
use App\Enums\SystemStage;
use App\Enums\VisitNextStep;
use App\Enums\VisitStatus;
use App\Models\Lead;
use App\Models\SiteVisit;
use App\Models\Unit;
use App\Models\User;
use App\Models\VisitFeedback;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Finishes a visit. The feedback is required, and what comes next is set in the same step. */
class SaveVisitFeedback
{
    public function __construct(
        private readonly ChangeStage $changeStage,
        private readonly SetNextAction $setNextAction,
        private readonly CloseLead $closeLead,
        private readonly MasterData $masterData,
        private readonly LogActivity $log,
    ) {}

    /** @param  array{interest: string, unit_ids?: list<int>, objection_ids?: list<int>, liked?: string|null, decision_maker_id?: int|null, needs_loan?: bool|null, loan_amount?: int|null, next_step: string, next_at?: CarbonImmutable|null, reason_id?: int|null}  $data */
    public function handle(SiteVisit $visit, array $data, User $actor): VisitFeedback
    {
        return DB::transaction(function () use ($visit, $data, $actor) {
            $visit = VisitLock::open($visit);
            $next = VisitNextStep::from($data['next_step']);
            $at = $data['next_at'] ?? null;

            if (! $visit->checked_in_at && $visit->scheduled_at->startOfDay()->isFuture()) {
                throw ValidationException::withMessages(['visit' => 'This visit has not taken place yet. Move it to today first.']);
            }

            if ($next !== VisitNextStep::Lost && $at === null) {
                throw ValidationException::withMessages(['next_date' => 'Choose when to follow up next']);
            }

            $needsLoan = $data['needs_loan'] ?? null;
            $feedback = VisitFeedback::create([
                'site_visit_id' => $visit->id, 'interest' => $data['interest'], 'liked' => ($data['liked'] ?? '') ?: null, 'decision_maker_id' => $data['decision_maker_id'] ?? null,
                'needs_loan' => $needsLoan, 'loan_amount' => $needsLoan ? ($data['loan_amount'] ?? null) : null, 'next_step' => $next, 'created_by' => $actor->id,
            ]);
            $feedback->objections()->sync($data['objection_ids'] ?? []);
            $feedback->units()->sync(Unit::query()->when($visit->project_id, fn ($query, int $project) => $query->where('project_id', $project))->whereKey($data['unit_ids'] ?? [])->pluck('id'));

            // Closed first, so finishing the follow-up below doesn't count it as called off.
            $visit->update(['status' => VisitStatus::Done, 'closed_at' => now()]);

            $lead = $visit->lead;
            $this->log->handle($lead, ActivityType::Visit, "Visit done: {$visit->projectName()}", $actor, $this->summary($feedback), $feedback->interest->label());

            $this->continue($lead, $next, $at, $data['reason_id'] ?? null, $actor);

            return $feedback;
        });
    }

    private function continue(Lead $lead, VisitNextStep $next, ?CarbonImmutable $at, ?int $reasonId, User $actor): void
    {
        $meaning = $lead->stage->system_meaning;

        if (! in_array($meaning, [SystemStage::VisitDone, SystemStage::Negotiation], true)) {
            $lead = $this->changeStage->handle($lead, $this->masterData->option('stage.visit_done'), $actor);
        }

        if ($next === VisitNextStep::Lost || $at === null) {
            $this->closeLead->handle($lead, SystemStage::Lost, ['reason_id' => $reasonId], $actor);

            return;
        }

        if ($next === VisitNextStep::Negotiation && $meaning !== SystemStage::Negotiation) {
            $lead = $this->changeStage->handle($lead, $this->masterData->option('stage.negotiation'), $actor);
        }

        $this->setNextAction->handle($lead, match ($next) {
            VisitNextStep::SecondVisit => new NextStep(FollowUpType::Visit, $at, 'Second site visit'),
            VisitNextStep::Negotiation => new NextStep(FollowUpType::Call, $at, 'Discuss price and unit'),
            default => new NextStep(FollowUpType::Call, $at, 'Follow up after the visit'),
        }, $actor);
    }

    private function summary(VisitFeedback $feedback): string
    {
        $feedback->load(['units', 'objections', 'decisionMaker']);

        return implode("\n", array_filter([
            $feedback->units->isNotEmpty() ? 'Saw '.$feedback->units->pluck('number')->implode(', ') : null,
            $feedback->liked ? "Liked: {$feedback->liked}" : null,
            $feedback->objections->isNotEmpty() ? 'Objections: '.$feedback->objections->pluck('label')->implode(', ') : null,
            $feedback->decisionMaker ? "Decides: {$feedback->decisionMaker->label}" : null,
        ]));
    }
}

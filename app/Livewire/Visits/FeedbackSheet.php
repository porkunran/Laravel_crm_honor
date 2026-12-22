<?php

namespace App\Livewire\Visits;

use App\Actions\Visits\SaveVisitFeedback;
use App\Domain\Support\MasterData;
use App\Domain\Support\Money;
use App\Enums\VisitNextStep;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Livewire\Concerns\WithNextStep;
use App\Models\SiteVisit;
use App\Models\Unit;
use App\Rules\VisitRules;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** What the customer thought. A visit can only be finished here, and the next step is part of it. */
class FeedbackSheet extends Component
{
    use WithActor, WithFormFeedback, WithNextStep;

    public const LABELS = ['interest' => 'Interest', 'unit_ids' => 'Units shown', 'objection_ids' => 'Objections', 'liked' => 'What they liked', 'decision_maker_id' => 'Who decides', 'needs_loan' => 'Loan needed', 'loan_amount' => 'Loan amount', 'next_step' => 'Next step', 'next_date' => 'Date', 'next_time' => 'Time', 'reason_id' => 'Reason'];

    public bool $open = false;

    #[Locked]
    public ?int $visitId = null;

    public string $interest = '';

    /** @var list<int> */
    public array $unit_ids = [];

    public ?int $unit_pick = null;

    /** @var list<int|string> */
    public array $objection_ids = [];

    public string $liked = '';

    public string $decision_maker_id = '';

    public string $needs_loan = '';

    public string $loan_amount = '';

    public string $next_step = '';

    public string $reason_id = '';

    #[On('open-visit-feedback')]
    public function show(int $visit): void
    {
        $this->visitId = $visit;
        $this->visit();
        $this->reset('interest', 'unit_ids', 'unit_pick', 'objection_ids', 'liked', 'decision_maker_id', 'needs_loan', 'loan_amount', 'next_step', 'reason_id');
        $this->resetNextStep('pick');
        $this->clearFormFeedback();
        $this->open = true;
    }

    public function updatedUnitPick(?int $value): void
    {
        if ($value && ! in_array($value, $this->unit_ids, true)) {
            $this->unit_ids[] = $value;
        }

        $this->unit_pick = null;
    }

    public function removeUnit(int $id): void
    {
        $this->unit_ids = array_values(array_diff($this->unit_ids, [$id]));
    }

    public function save(SaveVisitFeedback $action): void
    {
        $visit = $this->visit();
        $lost = $this->next_step === VisitNextStep::Lost->value;

        $this->submit(function () use ($visit, $action, $lost) {
            $data = $this->validate(VisitRules::feedback($this->next_step, $this->needs_loan === 'yes') + ($lost ? [] : $this->nextStepRules()), VisitRules::messages() + $this->nextStepMessages());

            return $action->handle($visit, [
                'interest' => $data['interest'], 'unit_ids' => $data['unit_ids'] ?? [], 'objection_ids' => array_map(intval(...), $data['objection_ids'] ?? []), 'liked' => $data['liked'],
                'decision_maker_id' => (int) $data['decision_maker_id'] ?: null, 'needs_loan' => ['yes' => true, 'no' => false][$data['needs_loan']] ?? null, 'loan_amount' => Money::parse($data['loan_amount']),
                'next_step' => $data['next_step'], 'next_at' => $lost ? null : $this->nextAt(), 'reason_id' => (int) $data['reason_id'] ?: null,
            ], $this->actor());
        });

        $this->open = false;
        $this->notify($lost ? 'Feedback saved. The lead is closed.' : 'Feedback saved. Next step set.');
        $this->dispatch('lead-updated');
    }

    public function render(MasterData $masterData): View
    {
        $visit = $this->open ? $this->visit() : null;

        return view('livewire.visits.feedback-sheet', [
            'visit' => $visit,
            'units' => $visit?->project_id ? Unit::query()->where('project_id', $visit->project_id)->orderBy('number')->pluck('number', 'id')->all() : [],
            'objections' => $masterData->labels('objection'),
            'decisionMakers' => $masterData->labels('decision_maker'),
            'reasons' => $masterData->labels('lost_reason'),
        ]);
    }

    private function visit(): SiteVisit
    {
        $visit = SiteVisit::with(['lead.customer', 'lead.stage', 'customer', 'project'])->findOrFail($this->visitId);
        $this->authorize('update', $visit);

        return $visit;
    }
}

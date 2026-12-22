<?php

namespace App\Livewire\Leads;

use App\Actions\Leads\ChangeStage;
use App\Actions\Leads\CloseLead;
use App\Domain\Support\MasterData;
use App\Domain\Support\Money;
use App\Enums\ProjectStatus;
use App\Enums\SystemStage;
use App\Enums\UnitStatus;
use App\Livewire\Concerns\WithLeadSheet;
use App\Livewire\Concerns\WithNextStep;
use App\Models\Lead;
use App\Models\MasterDataOption;
use App\Models\Project;
use App\Models\Unit;
use App\Rules\CloseLeadRules;
use App\Rules\MasterDataOptionRules;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/** Changes a lead's stage. Each target asks for what it needs: a visit time, a booking, or a reason. */
class StageSheet extends Component
{
    use WithLeadSheet, WithNextStep;

    public const LABELS = [
        'stage' => 'Stage', 'next_date' => 'Visit date', 'next_time' => 'Visit time', 'visit_date' => 'Visit date', 'reason_id' => 'Reason', 'note' => 'Note', 'booked_project_id' => 'Project', 'unit_label' => 'Unit', 'unit_id' => 'Unit', 'co_applicant' => 'Co-applicant', 'payment_mode_id' => 'Paid by', 'payment_reference' => 'Reference',
        'agreement_value' => 'Agreement value', 'booking_amount' => 'Booking amount', 'booked_on' => 'Booking date',
    ];

    public ?int $stage = null;

    public ?int $reason_id = null;

    public string $note = '';

    public ?int $booked_project_id = null;

    public ?int $unit_id = null;

    public string $unit_label = '';

    public string $co_applicant = '';

    public string $payment_mode_id = '';

    public string $payment_reference = '';

    public string $agreement_value = '';

    public string $booking_amount = '';

    public ?string $booked_on = null;

    public bool $close_others = false;

    #[On('open-stage')]
    public function show(MasterData $masterData, int $lead, ?int $stage = null, bool $close = false, ?int $unit = null): void
    {
        $record = $this->openFor($lead);

        $this->reset('reason_id', 'note', 'booked_project_id', 'unit_id', 'unit_label', 'co_applicant', 'payment_mode_id', 'payment_reference', 'agreement_value', 'booking_amount', 'close_others');
        $this->resetNextStep('pick');
        $this->booked_on = today()->toDateString();
        $this->stage = $stage ?? ($close ? $masterData->option('stage.lost')->id : $record->stage_id);

        // From the unit grid: the unit is already chosen.
        if ($unit && $chosen = Unit::query()->when($record->project_id, fn ($query, int $id) => $query->where('project_id', $id))->find($unit)) {
            $this->booked_project_id = $record->project_id ? null : $chosen->project_id;
            $this->unit_id = $chosen->id;
            $this->updatedUnitId();
        }
    }

    public function updatedBookedProjectId(): void
    {
        $this->reset('unit_id');
    }

    /** The list price is a starting point; the agreed value is often different. */
    public function updatedUnitId(): void
    {
        $lead = $this->lead();
        $unit = $this->unit_id ? Unit::with('configuration')->where('project_id', $lead->project_id ?? $this->booked_project_id)->find($this->unit_id) : null;

        if ($unit) {
            $this->agreement_value = (string) $unit->price();
            $this->resetValidation(['unit_id', 'agreement_value']);
        }
    }

    public function updatedStage(): void
    {
        $this->resetValidation();
        $this->reset('reason_id');
    }

    public function save(ChangeStage $changeStage, CloseLead $closeLead): void
    {
        $lead = $this->lead();

        $this->submit(function () use ($lead, $changeStage, $closeLead) {
            $this->validate(['stage' => ['required', 'integer', MasterDataOptionRules::choice('stage')]], ['stage.*' => 'Choose a stage']);

            $stage = MasterDataOption::findOrFail($this->stage);
            $meaning = $this->meaning();

            if ($meaning?->isOpen()) {
                $visit = $this->needsVisit($lead);
                $this->validate(['note' => ['nullable', 'string', 'max:2000']] + ($visit ? $this->nextStepRules() : []), ['note.max' => 'Shorten the note to 2,000 characters'] + $this->nextStepMessages());
                $changeStage->handle($lead, $stage, $this->actor(), $this->note, $visit ? $this->nextAt() : null);

                return;
            }

            $outcome = $meaning ?? SystemStage::Lost;
            $data = $this->validate(CloseLeadRules::rules($outcome, $lead, $this->projectHasUnits($lead)), CloseLeadRules::messages());

            $closeLead->handle($lead, $outcome, $outcome === SystemStage::Won ? [
                'project_id' => $data['booked_project_id'] ?? null,
                'agreement_value' => (int) Money::parse($data['agreement_value']),
                'booking_amount' => (int) Money::parse($data['booking_amount']),
                'unit_id' => (int) ($data['unit_id'] ?? 0) ?: null,
                'payment_mode_id' => (int) ($data['payment_mode_id'] ?? 0) ?: null,
            ] + $data : $data, $this->actor());
        });

        $this->saved(match ($this->meaning()) {
            SystemStage::Won => 'Booking saved. The lead is Won.',
            SystemStage::Lost, SystemStage::Disqualified => 'Lead closed. The customer is kept.',
            default => 'Stage updated',
        });
    }

    public function render(MasterData $masterData): View
    {
        $lead = $this->open ? $this->lead() : null;
        $meaning = $this->meaning();

        return view('livewire.leads.stage-sheet', [
            'lead' => $lead,
            'meaning' => $meaning,
            'stages' => $lead ? $masterData->labels('stage') : [],
            'needsVisit' => $lead && $meaning === SystemStage::VisitScheduled && $this->needsVisit($lead),
            'reasons' => $lead ? $masterData->labels($meaning === SystemStage::Disqualified ? 'disqualify_reason' : 'lost_reason') : [],
            'projects' => $lead && $meaning === SystemStage::Won && ! $lead->project_id
                ? Project::query()->where('is_draft', false)->whereNot('status', ProjectStatus::Closed)->orderBy('name')->pluck('name', 'id')->all() : [],
            'hasUnits' => $lead && $meaning === SystemStage::Won && $this->projectHasUnits($lead),
            'units' => $lead && $meaning === SystemStage::Won ? $this->unitsFor($lead) : [],
            'paymentModes' => $masterData->labels('payment_mode'),
            'others' => $lead && $meaning === SystemStage::Won
                ? $lead->customer->leads()->open()->visibleTo($this->actor())->whereKeyNot($lead->id)->with('project')->get()->map(fn (Lead $other) => $other->projectName())->implode(', ') : '',
        ]);
    }

    private function projectHasUnits(Lead $lead): bool
    {
        return Unit::query()->where('project_id', $lead->project_id ?? $this->booked_project_id)->exists();
    }

    /** @return array<int, string> free units, and those held for this customer first */
    private function unitsFor(Lead $lead): array
    {
        return Unit::query()->where('project_id', $lead->project_id ?? $this->booked_project_id)
            ->where(fn ($query) => $query->where('status', UnitStatus::Available)->orWhere(fn ($query) => $query->where('status', UnitStatus::Blocked)->whereHas('blockedLead', fn ($query) => $query->where('customer_id', $lead->customer_id))))
            ->with('configuration.propertyType')->orderByRaw('status = ? desc', [UnitStatus::Blocked->value])->orderBy('number')->get()
            ->mapWithKeys(fn (Unit $unit) => [$unit->id => "{$unit->number} · {$unit->configuration->name()} · ".Money::short($unit->price()).($unit->status === UnitStatus::Blocked ? ' · blocked for them' : '')])->all();
    }

    private function meaning(): ?SystemStage
    {
        return $this->stage ? MasterDataOption::query()->whereRelation('group', 'key', 'stage')->find($this->stage)?->system_meaning : null;
    }

    private function needsVisit(Lead $lead): bool
    {
        return $this->meaning() === SystemStage::VisitScheduled && $lead->nextFollowUp?->type->value !== 'visit';
    }
}

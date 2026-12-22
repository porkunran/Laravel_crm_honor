<?php

namespace App\Livewire\Leads;

use App\Actions\Leads\ChangeStage;
use App\Actions\Leads\CloseLead;
use App\Domain\Support\MasterData;
use App\Domain\Support\Money;
use App\Enums\ProjectStatus;
use App\Enums\SystemStage;
use App\Livewire\Concerns\WithLeadSheet;
use App\Livewire\Concerns\WithNextStep;
use App\Models\Lead;
use App\Models\MasterDataOption;
use App\Models\Project;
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
        'stage' => 'Stage', 'next_date' => 'Visit date', 'next_time' => 'Visit time', 'visit_date' => 'Visit date', 'reason_id' => 'Reason', 'note' => 'Note', 'booked_project_id' => 'Project', 'unit_label' => 'Unit',
        'agreement_value' => 'Agreement value', 'booking_amount' => 'Booking amount', 'booked_on' => 'Booking date',
    ];

    public ?int $stage = null;

    public ?int $reason_id = null;

    public string $note = '';

    public ?int $booked_project_id = null;

    public string $unit_label = '';

    public string $agreement_value = '';

    public string $booking_amount = '';

    public ?string $booked_on = null;

    public bool $close_others = false;

    #[On('open-stage')]
    public function show(MasterData $masterData, int $lead, ?int $stage = null, bool $close = false): void
    {
        $record = $this->openFor($lead);

        $this->reset('reason_id', 'note', 'booked_project_id', 'unit_label', 'agreement_value', 'booking_amount', 'close_others');
        $this->resetNextStep('pick');
        $this->booked_on = today()->toDateString();
        $this->stage = $stage ?? ($close ? $masterData->option('stage.lost')->id : $record->stage_id);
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
            $data = $this->validate(CloseLeadRules::rules($outcome, $lead), CloseLeadRules::messages());

            $closeLead->handle($lead, $outcome, $outcome === SystemStage::Won ? [
                'project_id' => $data['booked_project_id'] ?? null,
                'agreement_value' => (int) Money::parse($data['agreement_value']),
                'booking_amount' => (int) Money::parse($data['booking_amount']),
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
                ? Project::query()->whereNot('status', ProjectStatus::Closed)->orderBy('name')->pluck('name', 'id')->all() : [],
            'others' => $lead && $meaning === SystemStage::Won
                ? $lead->customer->leads()->open()->visibleTo($this->actor())->whereKeyNot($lead->id)->with('project')->get()->map(fn (Lead $other) => $other->projectName())->implode(', ') : '',
        ]);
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

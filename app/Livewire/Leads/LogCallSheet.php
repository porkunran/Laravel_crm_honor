<?php

namespace App\Livewire\Leads;

use App\Actions\Leads\LogCall;
use App\Domain\Support\DateText;
use App\Domain\Support\MasterData;
use App\Enums\FollowUpType;
use App\Livewire\Concerns\WithLeadSheet;
use App\Livewire\Concerns\WithNextStep;
use App\Models\Lead;
use App\Models\MasterDataOption;
use App\Rules\MasterDataOptionRules;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/** "Log call": what happened, an optional note, and what's next. */
class LogCallSheet extends Component
{
    use WithLeadSheet, WithNextStep;

    public const LABELS = ['outcome' => 'What happened', 'note' => 'Note', 'reason_id' => 'Reason', 'next_choice' => 'Next follow-up', 'next_date' => 'Date', 'next_time' => 'Time', 'next_title' => 'What for'];

    /** Outcomes that need a time from the person; the rest decide it themselves or close the lead. */
    private const NEEDS_TIME = ['connected', 'callback', 'visit_fixed', 'future_prospect'];

    public ?int $outcome = null;

    public string $note = '';

    public ?int $reason_id = null;

    #[On('open-log-call')]
    public function show(int $lead): void
    {
        $this->openFor($lead);
        $this->reset('outcome', 'note', 'reason_id');
        $this->resetNextStep();
    }

    public function updatedOutcome(MasterData $masterData): void
    {
        $key = $this->outcomeKey();

        $this->resetValidation();
        // A date is the only sensible answer for a visit or a far-off revisit.
        $this->next_choice = in_array($key, ['visit_fixed', 'future_prospect'], true) ? 'pick' : '';
        $this->reason_id = $key === 'not_interested' ? $masterData->option('lost_reason.not_interested')->id : null;
    }

    public function save(LogCall $action): void
    {
        $lead = $this->lead();

        $this->submit(function () use ($action, $lead) {
            $key = $this->outcomeKey();
            $needsTime = in_array($key, self::NEEDS_TIME, true);

            $this->validate([
                'outcome' => ['required', 'integer', MasterDataOptionRules::choice('call_outcome')],
                'note' => ['nullable', 'string', 'max:2000'],
                'reason_id' => $key === 'not_interested' ? ['required', 'integer', MasterDataOptionRules::choice('lost_reason')] : ['nullable'],
            ] + ($needsTime ? $this->nextStepRules() : []), [
                'outcome.*' => 'Choose what happened on the call',
                'note.max' => 'Shorten the note to 2,000 characters',
                'reason_id.*' => 'Choose a reason',
            ] + $this->nextStepMessages());

            $keep = $needsTime && $this->next_choice === 'keep';
            $next = $needsTime && ! $keep ? $this->nextStep($key === 'visit_fixed' ? FollowUpType::Visit : null) : null;

            $action->handle($lead, MasterDataOption::findOrFail($this->outcome), $this->actor(), $this->note, $next, $keep, $this->reason_id);
        });

        $this->saved('Call logged');
    }

    public function render(MasterData $masterData): View
    {
        $lead = $this->open ? $this->lead() : null;

        return view('livewire.leads.log-call-sheet', [
            'lead' => $lead,
            'outcomes' => $lead ? $masterData->labels('call_outcome') : [],
            'reasons' => $lead ? $masterData->labels('lost_reason') : [],
            'key' => $this->outcomeKey(),
            'effect' => $lead ? $this->effect($lead) : null,
            'nextOptions' => $lead ? $this->choices($lead) : [],
        ]);
    }

    /** @return array<string, array{0: string, 1: string}> */
    private function choices(Lead $lead): array
    {
        $current = $lead->nextFollowUp;
        $keep = $current?->due_at->isFuture() ? ['keep' => ['Keep: '.$current->type->label(), DateText::moment($current->due_at)]] : [];

        return $this->nextOptions(['in_2h', 'tomorrow', 'pick']) + $keep;
    }

    private function effect(Lead $lead): ?string
    {
        $stage = $lead->stage->system_key === 'stage.new' ? 'Contacted' : $lead->stage->label;

        return match ($this->outcomeKey()) {
            null => null,
            'rnr' => 'The CRM sets the next try by itself: 2 hours, then the next day, then 3 days. After that your manager takes a look.',
            'visit_fixed' => 'Stage moves to Visit scheduled',
            'future_prospect' => "Stage: {$stage} · marked Future prospect until the date you pick",
            'not_interested' => 'The lead closes as Lost. The customer is kept for future projects.',
            'wrong_number' => 'The lead closes as Disqualified',
            'callback' => "Stage: {$stage} · marked Callback",
            default => "Stage: {$stage}",
        };
    }

    private function outcomeKey(): ?string
    {
        $key = $this->outcome ? MasterDataOption::query()->whereRelation('group', 'key', 'call_outcome')->find($this->outcome)?->system_key : null;

        return $key ? substr($key, strlen('call_outcome.')) : null;
    }
}

<?php

namespace App\Livewire\Matches;

use App\Actions\Matches\LogMatchCall;
use App\Domain\Support\MasterData;
use App\Enums\FollowUpType;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Livewire\Concerns\WithNextStep;
use App\Models\MasterDataOption;
use App\Models\ProjectMatch;
use App\Rules\MasterDataOptionRules;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** "Log call" on a match: what the customer said about the project. */
class CallSheet extends Component
{
    use WithActor, WithFormFeedback, WithNextStep;

    public const LABELS = ['outcome' => 'What happened', 'note' => 'Note', 'reason_id' => 'Reason', 'next_choice' => 'Next follow-up', 'next_date' => 'Date', 'next_time' => 'Time', 'next_title' => 'What for'];

    #[Locked]
    public ?int $matchId = null;

    public bool $open = false;

    public string $outcome = '';

    public string $note = '';

    public string $reason_id = '';

    #[On('open-match-call')]
    public function show(int $match): void
    {
        $this->matchId = $match;
        $this->match();
        $this->reset('outcome', 'note', 'reason_id');
        $this->resetNextStep();
        $this->clearFormFeedback();
        $this->open = true;
    }

    public function updatedOutcome(): void
    {
        $this->resetValidation();
        $this->next_choice = in_array($this->outcomeKey(), ['call_outcome.visit_fixed', 'call_outcome.future_prospect'], true) ? 'pick' : '';
    }

    public function save(LogMatchCall $action): void
    {
        $match = $this->match();

        $lead = $this->submit(function () use ($action, $match) {
            $key = $this->outcomeKey();
            $isInterested = in_array($key, LogMatchCall::INTERESTED, true);

            $this->validate([
                'outcome' => ['required', 'integer', MasterDataOptionRules::choice('call_outcome')],
                'note' => ['nullable', 'string', 'max:2000'],
                'reason_id' => $key === 'call_outcome.not_interested' ? ['required', 'integer', MasterDataOptionRules::choice('dismiss_reason')] : ['nullable'],
            ] + ($isInterested ? $this->nextStepRules() : []), [
                'outcome.*' => 'Choose what happened on the call',
                'note.max' => 'Shorten the note to 2,000 characters',
                'reason_id.*' => 'Choose a reason',
            ] + $this->nextStepMessages());

            return $action->handle($match, MasterDataOption::findOrFail((int) $this->outcome), $this->actor(), $this->note,
                $isInterested ? $this->nextStep($key === 'call_outcome.visit_fixed' ? FollowUpType::Visit : null) : null,
                $key === 'call_outcome.not_interested' ? MasterDataOption::findOrFail((int) $this->reason_id) : null);
        });

        $this->open = false;

        if ($lead) {
            session()->flash('snackbar', "Call logged. New lead {$lead->code} created for {$match->customer->name}");
            $this->redirectRoute($this->actor()->can('view', $lead) ? 'leads.show' : 'leads.index', $lead);

            return;
        }

        $this->notify('Call logged');
        $this->dispatch('match-updated');
    }

    public function render(MasterData $masterData): View
    {
        $key = $this->outcomeKey();

        return view('livewire.matches.call-sheet', [
            'match' => $this->open ? $this->match() : null,
            'outcomes' => $this->open ? $masterData->labels('call_outcome') : [],
            'reasons' => $this->open ? $masterData->labels('dismiss_reason') : [],
            'key' => $key,
            'nextOptions' => $this->nextOptions(['in_2h', 'tomorrow', 'pick']),
            'effect' => match (true) {
                $key === null => null,
                in_array($key, LogMatchCall::INTERESTED, true) => 'Opens a new lead for this project, with this follow-up',
                $key === 'call_outcome.rnr' => 'The match stays in the list, so you can try again',
                $key === 'call_outcome.not_interested' => 'This project is not suggested to them again',
                $key === 'call_outcome.wrong_number' => 'The match is dismissed. Correct the number on the customer\'s profile.',
                default => 'Marked as contacted, with a reminder. If they are interested, choose Callback or Visit fixed instead.',
            },
        ]);
    }

    /** Access is checked again on every request. */
    private function match(): ProjectMatch
    {
        $match = ProjectMatch::with(['customer', 'project'])->whereHas('customer')->findOrFail($this->matchId);
        $this->authorize('update', $match);

        return $match;
    }

    private function outcomeKey(): ?string
    {
        return $this->outcome === '' ? null : MasterDataOption::query()->whereRelation('group', 'key', 'call_outcome')->find((int) $this->outcome)?->system_key;
    }
}

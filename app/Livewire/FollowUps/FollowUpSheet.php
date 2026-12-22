<?php

namespace App\Livewire\FollowUps;

use App\Actions\FollowUps\CompleteFollowUp;
use App\Actions\FollowUps\RescheduleFollowUp;
use App\Livewire\Concerns\WithLeadSheet;
use App\Livewire\Concerns\WithNextStep;
use App\Models\FollowUp;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** "Done" (which asks for the next step) and "Move" for the next action on a lead. */
class FollowUpSheet extends Component
{
    use WithLeadSheet, WithNextStep;

    public const LABELS = ['note' => 'Note', 'next_choice' => 'When', 'next_date' => 'Date', 'next_time' => 'Time', 'next_title' => 'What for'];

    #[Locked]
    public bool $moving = false;

    #[Locked]
    public ?int $followUpId = null;

    public string $note = '';

    #[On('open-follow-up-done')]
    public function done(int $lead): void
    {
        $this->begin($lead, moving: false);
    }

    #[On('open-follow-up-move')]
    public function move(int $lead): void
    {
        $this->begin($lead, moving: true);
    }

    public function save(CompleteFollowUp $complete, RescheduleFollowUp $reschedule): void
    {
        $followUp = FollowUp::findOrFail($this->followUpId);
        $this->authorize('update', $followUp);

        $this->submit(function () use ($followUp, $complete, $reschedule) {
            $this->validate(['note' => ['nullable', 'string', 'max:2000']] + $this->nextStepRules(), ['note.max' => 'Shorten the note to 2,000 characters'] + $this->nextStepMessages());

            if ($this->moving) {
                $reschedule->handle($followUp, $this->nextAt(), $this->actor(), $this->note);
            } else {
                $complete->handle($followUp, $this->actor(), $this->note, $this->nextStep());
            }
        });

        $this->saved($this->moving ? 'Follow-up moved' : 'Done. Next step set.');
    }

    public function closeInstead(): void
    {
        $lead = $this->lead();

        $this->open = false;
        $this->dispatch('open-stage', lead: $lead->id, close: true);
    }

    public function render(): View
    {
        return view('livewire.follow-ups.follow-up-sheet', [
            'lead' => $lead = $this->open ? $this->lead() : null,
            'followUp' => $lead ? FollowUp::find($this->followUpId) : null,
            'nextOptions' => $this->nextOptions(['in_2h', 'tomorrow', 'pick']),
        ]);
    }

    private function begin(int $leadId, bool $moving): void
    {
        $followUp = $this->openFor($leadId)->nextFollowUp;

        if ($followUp === null) {
            $this->open = false;

            throw ValidationException::withMessages(['lead' => 'This lead is already closed']);
        }

        $this->reset('note');
        $this->resetNextStep();
        $this->followUpId = $followUp->id;
        $this->moving = $moving;
    }
}

<div>
    <x-ui.slide-over :title="$moving ? 'Move follow-up' : 'Mark as done'" id="follow-up" wire:model="open">
        @if ($lead && $followUp)
            <x-crm.sheet-form :labels="\App\Livewire\FollowUps\FollowUpSheet::LABELS" :show="$showErrorSummary" :save="$moving ? 'Move' : 'Save'">
                <p class="rounded-control bg-sunken px-3.5 py-3 text-sm"><span class="font-semibold">{{ $followUp->title }}</span><br><span class="num text-xs text-muted">{{ $lead->customer->name }} · {{ \App\Domain\Support\DateText::moment($followUp->due_at) }}@if ($followUp->move_count) · moved {{ $followUp->move_count }} {{ $followUp->move_count === 1 ? 'time' : 'times' }}@endif</span></p>
                @if ($moving)
                    <x-crm.next-step label="Move to" :options="$nextOptions" :choice="$next_choice" :date="$next_date" />
                    <x-ui.input label="Why" name="note" optional wire:model="note" placeholder="e.g. Customer is travelling" autocomplete="off" />
                @else
                    <x-ui.textarea label="How did it go?" name="note" optional rows="2" wire:model="note" />
                    <x-crm.next-step label="What's next?" :options="$nextOptions" :choice="$next_choice" :date="$next_date" kind />
                    <x-ui.button variant="ghost" class="self-start" wire:click="closeInstead">No next step? Close the lead</x-ui.button>
                @endif
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>

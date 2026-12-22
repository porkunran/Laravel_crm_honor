<div>
    <x-ui.slide-over :title="$match ? 'Log call with '.$match->customer->name : 'Log call'" id="match-call" wire:model="open">
        @if ($match)
            <x-crm.sheet-form :labels="\App\Livewire\Matches\CallSheet::LABELS" :show="$showErrorSummary">
                <p class="text-sm text-muted">About {{ $match->project->name }}</p>
                <x-ui.chips label="1. What happened?" name="outcome" :options="$outcomes" wire:model.live="outcome" :hint="$effect" />
                <x-ui.textarea label="2. Note" name="note" optional rows="2" wire:model="note" placeholder="e.g. Wants to see it with family" />
                @if ($key === 'call_outcome.not_interested')
                    <x-ui.select label="3. Reason" name="reason_id" required placeholder="Choose a reason" :options="$reasons" wire:model="reason_id" />
                @elseif ($key === 'call_outcome.visit_fixed')
                    <x-crm.date-time label="3. Visit date" :date="$next_date" />
                @elseif ($key === 'call_outcome.future_prospect')
                    <x-crm.date-time label="3. Revisit on" :date="$next_date" />
                @elseif ($key === 'call_outcome.callback')
                    <x-crm.next-step label="3. Next follow-up" :options="$nextOptions" :choice="$next_choice" :date="$next_date" kind />
                @endif
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>

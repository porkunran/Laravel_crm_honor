<div>
    <x-ui.slide-over :title="$lead ? 'Log call with '.$lead->customer->name : 'Log call'" id="log-call" wire:model="open">
        @if ($lead)
            <x-crm.sheet-form :labels="\App\Livewire\Leads\LogCallSheet::LABELS" :show="$showErrorSummary">
                <x-ui.chips label="1. What happened?" name="outcome" :options="$outcomes" wire:model.live="outcome" :hint="$effect" />
                <x-ui.textarea label="2. Note" name="note" optional rows="2" wire:model="note" placeholder="e.g. Wants Tower B, east facing" />
                @if ($key === 'not_interested')
                    <x-ui.select label="3. Reason" name="reason_id" required :options="$reasons" wire:model="reason_id" />
                @elseif ($key === 'visit_fixed')
                    <x-crm.date-time label="3. Visit date" :date="$next_date" />
                @elseif ($key === 'future_prospect')
                    <x-crm.date-time label="3. Revisit on" :date="$next_date" />
                @elseif (in_array($key, ['connected', 'callback'], true))
                    <x-crm.next-step label="3. Next follow-up" :options="$nextOptions" :choice="$next_choice" :date="$next_date" kind />
                @endif
                @if ($brokers !== null)
                    <x-ui.combobox label="Which broker brought them?" name="broker_id" optional :options="$brokers" :value="$broker_id" wire:model="broker_id" placeholder="Search brokers…" hint="This lead came from a broker, but the name is missing. If you don't know yet, we ask again on the next call." />
                @endif
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>

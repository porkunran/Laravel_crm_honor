<div>
    <x-ui.slide-over title="Reassign" id="reassign" wire:model="open">
        @if ($open)
            <x-crm.sheet-form :labels="\App\Livewire\Leads\ReassignSheet::LABELS" :show="$showErrorSummary" save="Reassign" busy="Moving…">
                @if ($leadIds)
                    <p class="rounded-control bg-sunken px-3.5 py-3 text-sm font-semibold">{{ count($leadIds) }} {{ count($leadIds) === 1 ? 'lead' : 'leads' }} selected</p>
                @else
                    <x-ui.select label="Move everything from" name="from_id" required placeholder="Choose a person" :options="$leavers" wire:model.live="from_id" :hint="$preview ? 'They have '.$preview : null" />
                @endif
                <x-ui.select label="Give to" name="to_id" required placeholder="Choose a person" :options="$people" wire:model="to_id" />
                <p class="text-xs text-muted">Open leads move with their follow-ups. {{ $leadIds ? 'A customer moves too, unless their current owner still has another open lead with them.' : 'All customers this person looks after move too, even without an open lead.' }} It is recorded on each timeline, and the new owner gets one alert.</p>
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>

{{-- Asks why a match is dismissed. The screen's component uses the WithMatches trait. --}}
@props(['open', 'reasons', 'showSummary' => false])
<x-ui.slide-over title="Dismiss match" id="dismiss-match" wire:model="open">
    @if ($open)
        <x-crm.sheet-form :labels="['reason_id' => 'Reason']" :show="$showSummary" save="Dismiss">
            <x-ui.select label="Reason" name="reason_id" required placeholder="Choose a reason" hint="This customer is not suggested for this project again" :options="$reasons" wire:model="reason_id" />
        </x-crm.sheet-form>
    @endif
</x-ui.slide-over>

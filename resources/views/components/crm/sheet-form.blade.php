{{-- The body every lead sheet shares: error summary, fields, Cancel and Save. --}}
@props(['labels' => [], 'show' => false, 'save' => 'Save', 'busy' => 'Saving…'])
<form wire:submit="save" data-guard novalidate class="flex min-h-0 flex-1 flex-col">
    <div class="flex flex-1 flex-col gap-4 overflow-y-auto p-5">
        <x-ui.error-summary :$show :$labels />
        {{ $slot }}
    </div>
    <div class="flex gap-2.5 border-t border-line p-4 pb-[max(1rem,env(safe-area-inset-bottom))]">
        <x-ui.button size="lg" variant="secondary" class="flex-1" x-on:click="close()">Cancel</x-ui.button>
        <x-ui.button size="lg" type="submit" class="flex-[2]" loading="save" :loading-text="$busy">{{ $save }}</x-ui.button>
    </div>
</form>

<div class="flex max-w-3xl flex-col gap-5">
    <x-layout.page-header title="Lead sources" description="Where leads come from, in forms, filters and reports">
        <x-ui.button icon="plus" wire:click="create">Add source</x-ui.button>
    </x-layout.page-header>

    <ul class="divide-y divide-line rounded-card border border-line bg-surface shadow-card">
        @foreach ($sources as $source)
            <li wire:key="source-{{ $source->id }}" class="flex flex-wrap items-center gap-x-2 gap-y-1 px-3 py-2 sm:px-4">
                <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                    <span class="text-sm font-semibold">{{ $source->name }}</span>
                    @if ($source->system_key)<span class="text-xs text-muted">Built in</span>@endif
                    @unless ($source->is_active)<x-ui.badge>Hidden</x-ui.badge>@endunless
                </div>
                <div class="flex items-center">
                    <x-ui.icon-button icon="arrow-up" :label="'Move '.$source->name.' up'" wire:click="move({{ $source->id }}, -1)" :disabled="$loop->first" />
                    <x-ui.icon-button icon="arrow-down" :label="'Move '.$source->name.' down'" wire:click="move({{ $source->id }}, 1)" :disabled="$loop->last" />
                    <x-ui.icon-button icon="edit" :label="'Rename '.$source->name" wire:click="edit({{ $source->id }})" />
                    @if ($source->is_active)
                        <x-ui.icon-button icon="x" :label="'Hide '.$source->name" wire:click="setActive({{ $source->id }}, false)" />
                    @else
                        <x-ui.icon-button icon="check" :label="'Show '.$source->name.' again'" wire:click="setActive({{ $source->id }}, true)" />
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
    <p class="text-xs text-muted">Hiding a source only takes it off the forms and Excel imports. Its leads keep it, and leads that arrive by themselves from a website, portal, advert or WhatsApp still use it. Sources are never deleted.</p>

    <x-ui.slide-over :title="$editing ? 'Rename source' : 'Add source'" id="source-form" wire:model="formOpen">
        <x-crm.sheet-form :labels="\App\Livewire\Settings\Sources::LABELS" :show="$showErrorSummary">
            <x-ui.input label="Name" name="name" required autocomplete="off" wire:model.live.blur="name" placeholder="e.g. Property expo" />
        </x-crm.sheet-form>
    </x-ui.slide-over>
</div>

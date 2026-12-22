<div class="flex flex-col gap-5">
    <x-layout.page-header title="Locations" description="Corridors and the localities inside them. Matching gives full points for the same locality and part points for the same corridor.">
        <x-ui.button icon="plus" wire:click="create">Add corridor</x-ui.button>
    </x-layout.page-header>

    <x-ui.input label="Search" name="search" type="search" placeholder="Locality, corridor or another spelling" wire:model.live.debounce.300ms="search" class="max-w-md" />

    @forelse ($corridors as $corridor)
        <x-ui.card wire:key="corridor-{{ $corridor->id }}">
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <h2 class="text-base font-semibold">{{ $corridor->name }}</h2>
                @unless ($corridor->is_active)<x-ui.badge>Hidden</x-ui.badge>@endunless
                <div class="ml-auto flex items-center gap-1">
                    <x-ui.icon-button icon="edit" :label="'Edit '.$corridor->name" wire:click="edit({{ $corridor->id }})" />
                    <x-ui.button size="sm" variant="secondary" :aria-label="'Add locality to '.$corridor->name" icon="plus" wire:click="create({{ $corridor->id }})">Add locality</x-ui.button>
                </div>
            </div>
            @if ($corridor->localities->isEmpty())
                <p class="text-sm text-muted">No localities yet.</p>
            @else
                <ul class="flex flex-wrap gap-2">
                    @foreach ($corridor->localities as $locality)
                        <li wire:key="locality-{{ $locality->id }}">
                            <button type="button" wire:click="edit({{ $locality->id }})" @class(['inline-flex min-h-9 items-center rounded-full border border-line px-3 text-[13px] hover:border-brand-line hover:bg-brand-soft pointer-coarse:min-h-control', 'text-muted line-through' => ! $locality->is_active])>
                                <span class="sr-only">Edit </span>{{ $locality->name }}@unless ($locality->is_active)<span class="sr-only"> (hidden)</span>@endunless
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>
    @empty
        <x-ui.card as="div"><x-ui.empty-state title="No location found" icon="map-pin">Try another spelling, or add it to a corridor.</x-ui.empty-state></x-ui.card>
    @endforelse

    <x-ui.slide-over :title="($editing ? 'Edit ' : 'Add ').($isLocality ? 'locality' : 'corridor')" id="location-form" wire:model="formOpen">
        <form wire:submit="save" data-guard novalidate class="flex min-h-0 flex-1 flex-col">
            <div class="flex flex-1 flex-col gap-4 overflow-y-auto p-5">
                <x-ui.error-summary :show="$showErrorSummary" :labels="\App\Livewire\Settings\Locations::LABELS" />
                <x-ui.input label="Name" name="name" wire:model.live.blur="name" required autocomplete="off" />
                @if ($isLocality)<x-ui.select label="Corridor" name="parent_id" placeholder="Choose…" :options="$corridorOptions" wire:model.live="parent_id" required />@endif
                <x-ui.textarea label="Other spellings" name="aliases" rows="2" wire:model.live.blur="aliases" optional hint="Separate with commas, e.g. Thuraipakkam, Oggiyam Thoraipakkam" />
                @if ($editing)
                    <x-ui.button size="sm" variant="secondary" class="self-start" wire:click="setActive({{ $editing->id }}, {{ $editing->is_active ? 'false' : 'true' }})">{{ $editing->is_active ? 'Hide from new entries' : 'Show in new entries again' }}</x-ui.button>
                @endif
            </div>
            <div class="flex gap-2.5 border-t border-line p-4">
                <x-ui.button size="lg" variant="secondary" class="flex-1" x-on:click="close()">Cancel</x-ui.button>
                <x-ui.button size="lg" type="submit" class="flex-[2]" loading="save">Save</x-ui.button>
            </div>
        </form>
    </x-ui.slide-over>
</div>

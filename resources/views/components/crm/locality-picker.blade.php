{{-- For components that use the WithLocalities trait. --}}
@props(['names', 'chosen'])
<div class="flex flex-col gap-2">
    <x-ui.combobox wire:key="locality-{{ implode('-', $chosen) }}" label="Preferred locations" name="locality_pick" id="f-locality-ids" optional :options="array_diff_key($names, array_flip($chosen))" placeholder="Add a location…" wire:model.live="locality_pick" />
    @if ($chosen)
        <ul class="flex flex-wrap gap-1.5" aria-label="Chosen locations">
            @foreach ($chosen as $id)
                <li wire:key="chosen-{{ $id }}" class="inline-flex items-center rounded-full bg-brand-soft pl-3 text-[13px] font-semibold text-brand-ink">{{ $names[$id] ?? 'Hidden location' }}
                    <button type="button" wire:click="removeLocality({{ $id }})" aria-label="Remove {{ $names[$id] ?? 'location' }}" class="flex size-9 items-center justify-center"><x-ui.icon name="x" class="size-3.5" /></button></li>
            @endforeach
        </ul>
    @endif
</div>

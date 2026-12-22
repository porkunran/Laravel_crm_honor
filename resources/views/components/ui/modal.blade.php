{{-- Centred dialog. Open with wire:model on a boolean, or x-model inside Alpine. --}}
@props(['title', 'id' => 'modal-'.\Illuminate\Support\Str::slug($title)])
<div x-data="{ open: false }" x-modelable="open" {{ $attributes->whereStartsWith(['wire:model', 'x-model']) }} x-on:keydown.escape.window="open = false">
    <template x-teleport="body">
        <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-title">
            <div x-show="open" x-transition.opacity x-on:click="open = false" class="absolute inset-0 bg-black/50"></div>
            <div x-show="open" x-transition x-trap.noscroll="open" class="relative w-full max-w-md rounded-t-sheet bg-surface p-5 shadow-pop sm:rounded-card">
                <div class="mb-3 flex items-start justify-between gap-3">
                    <h2 id="{{ $id }}-title" class="text-lg font-bold">{{ $title }}</h2>
                    <x-ui.icon-button icon="x" label="Close" x-on:click="open = false" class="-mr-2 -mt-2" />
                </div>
                <div class="text-sm">{{ $slot }}</div>
                @isset($footer)<div class="mt-5 flex justify-end gap-2.5">{{ $footer }}</div>@endisset
            </div>
        </div>
    </template>
</div>

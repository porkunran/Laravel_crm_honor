{{-- Panel from the right on desktop, sheet from the bottom on phones. Asks before dropping unsaved changes. --}}
@props(['title', 'id' => 'panel-'.\Illuminate\Support\Str::slug($title)])
<div x-data="{ open: false, close() { if (window.hasUnsavedChanges?.() && ! confirm('Leave without saving your changes?')) return; window.dispatchEvent(new Event('form-discarded')); this.open = false } }"
    x-modelable="open" {{ $attributes->whereStartsWith(['wire:model', 'x-model']) }} x-on:keydown.escape.window="if (open) close()">
    <div x-show="open" x-cloak class="fixed inset-0 z-40 flex items-end justify-end sm:items-stretch" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-title">
        <div x-show="open" x-transition.opacity x-on:click="close()" class="absolute inset-0 bg-black/50"></div>
        <div x-show="open" x-trap.noscroll="open"
            x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-y-full sm:translate-x-full sm:translate-y-0" x-transition:enter-end="translate-0"
            x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="translate-0" x-transition:leave-end="translate-y-full sm:translate-x-full sm:translate-y-0"
            class="relative flex max-h-[92dvh] w-full flex-col rounded-t-sheet bg-surface shadow-pop sm:h-full sm:max-h-none sm:max-w-md sm:rounded-none">
            <div class="flex items-center justify-between gap-3 border-b border-line py-2 pl-5 pr-2">
                <h2 id="{{ $id }}-title" class="text-lg font-bold">{{ $title }}</h2>
                <x-ui.icon-button icon="x" label="Close" x-on:click="close()" />
            </div>
            {{ $slot }}
        </div>
    </div>
</div>

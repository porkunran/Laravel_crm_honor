@props([
    'variant' => 'primary', // primary, secondary, ghost, danger
    'size' => 'md', // sm, md, lg
    'type' => 'button',
    'href' => null,
    'icon' => null,
    'loading' => null, // Livewire action name: locks the button and shows "Saving…" while it runs
    'loadingText' => 'Saving…',
])
@php
    // Livewire locks submit buttons itself. Locking them here as well would leave them locked after a failed request.
    $classes = [
        'inline-flex items-center justify-center gap-2 rounded-control font-semibold transition-colors',
        'disabled:cursor-not-allowed disabled:opacity-60 aria-disabled:cursor-not-allowed aria-disabled:opacity-60',
        match ($size) {
            'sm' => 'min-h-9 px-3 text-[13px] pointer-coarse:min-h-control',
            'lg' => 'min-h-control-lg px-5 text-[15px]',
            default => 'min-h-control px-4 text-sm',
        },
        match ($variant) {
            'secondary' => 'border border-line bg-surface text-ink hover:bg-sunken',
            'ghost' => 'text-brand-ink hover:bg-brand-soft',
            'danger' => 'bg-[#b91c1c] text-white hover:bg-[#991b1b]',
            default => 'bg-brand text-on-brand hover:bg-brand-hover',
        },
    ];
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        @if ($icon)<x-ui.icon :name="$icon" class="size-4.5" />@endif
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}
        @if ($loading) @if ($type !== 'submit') wire:loading.attr="disabled" @endif wire:target="{{ $loading }}" x-bind:disabled="$store.connection.offline" @endif>
        @if ($loading)
            <span class="contents" wire:loading.remove wire:target="{{ $loading }}">
                @if ($icon)<x-ui.icon :name="$icon" class="size-4.5" />@endif
                {{ $slot }}
            </span>
            <span class="hidden items-center gap-2" wire:loading.class.remove="hidden" wire:loading.class="inline-flex" wire:target="{{ $loading }}"><x-ui.spinner /> {{ $loadingText }}</span>
        @else
            @if ($icon)<x-ui.icon :name="$icon" class="size-4.5" />@endif
            {{ $slot }}
        @endif
    </button>
@endif

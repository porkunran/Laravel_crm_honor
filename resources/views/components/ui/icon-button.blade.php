@props(['icon', 'label', 'href' => null])
@php $classes = 'inline-flex size-control shrink-0 items-center justify-center rounded-control text-muted hover:bg-sunken hover:text-ink disabled:cursor-not-allowed disabled:opacity-40'; @endphp
@if ($href)
    <a href="{{ $href }}" aria-label="{{ $label }}" title="{{ $label }}" {{ $attributes->class($classes) }}><x-ui.icon :name="$icon" /></a>
@else
    <button type="button" aria-label="{{ $label }}" title="{{ $label }}" {{ $attributes->class($classes) }}><x-ui.icon :name="$icon" /></button>
@endif

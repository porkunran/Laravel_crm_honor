{{-- A value to copy into another system. --}}
@props(['label', 'value', 'hint' => null])
@php $id = 'copy-'.\Illuminate\Support\Str::slug($label); @endphp
<x-ui.field :$label :$id :$hint>
    <div class="flex gap-2" x-data="{ copied: false }">
        <input id="{{ $id }}" type="text" readonly value="{{ $value }}" x-ref="value" x-on:focus="$el.select()" class="control min-w-0 flex-1 bg-sunken font-mono text-[13px]">
        <x-ui.button variant="secondary" size="lg" :aria-label="'Copy '.$label" x-on:click="$refs.value.select(); (navigator.clipboard?.writeText($refs.value.value) ?? Promise.resolve(document.execCommand('copy'))).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"><span x-text="copied ? 'Copied' : 'Copy'" aria-live="polite">Copy</span></x-ui.button>
    </div>
</x-ui.field>

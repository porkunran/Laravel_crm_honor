@props(['label', 'name', 'id' => null, 'hint' => null])
@php $id ??= 'f-'.str_replace(['.', '_'], '-', $name); @endphp
<label for="{{ $id }}" {{ $attributes->only('class')->class('flex min-h-control cursor-pointer items-center gap-3') }}>
    <span class="relative inline-flex">
        <input id="{{ $id }}" name="{{ $name }}" type="checkbox" role="switch" {{ $attributes->except('class') }} class="peer sr-only">
        <span class="h-6 w-11 rounded-full bg-control transition-colors peer-checked:bg-brand peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand"></span>
        <span class="absolute left-0.5 top-0.5 size-5 rounded-full bg-white transition-transform peer-checked:translate-x-5"></span>
    </span>
    <span class="text-sm"><span class="font-semibold">{{ $label }}</span>@if ($hint)<span class="block text-xs text-muted">{{ $hint }}</span>@endif</span>
</label>

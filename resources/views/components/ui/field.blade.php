{{-- Label, hint and error message around one control. Used by input, select, combobox, textarea and date picker. --}}
@props(['label', 'id', 'name' => null, 'hint' => null, 'required' => false, 'optional' => false, 'error' => null])
@php $message = $error ?? ($name ? $errors->first($name) : null); @endphp
<div {{ $attributes->class('flex flex-col gap-1.5') }}>
    <label for="{{ $id }}" id="{{ $id }}-label" class="text-[13px] font-semibold text-ink">
        {{ $label }}@if ($required)<span aria-hidden="true"> *</span><span class="sr-only"> (required)</span>@endif
        @if ($optional)<span class="font-normal text-muted">(optional)</span>@endif
    </label>
    {{ $slot }}
    @if ($message)
        <p id="{{ $id }}-error" class="flex items-start gap-1.5 text-xs text-danger-ink"><x-ui.icon name="alert" class="size-4" /> {{ $message }}</p>
    @elseif ($hint)
        <p id="{{ $id }}-hint" class="text-xs text-muted">{{ $hint }}</p>
    @endif
</div>

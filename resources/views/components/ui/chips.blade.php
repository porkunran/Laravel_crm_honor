{{-- One choice from a few, shown as chips. $options is [value => label] or [value => [label, small text]]. Bind with wire:model. --}}
@props(['label', 'name', 'options' => [], 'id' => null, 'hint' => null, 'required' => false, 'optional' => false, 'columns' => null])
@php
    $id ??= 'f-'.str_replace(['.', '_'], '-', $name);
    $message = $errors->first($name);
@endphp
<fieldset {{ $attributes->only('class')->class('flex min-w-0 flex-col') }} @if ($message) aria-describedby="{{ $id }}-error" @endif>
    <legend class="mb-1.5 text-[13px] font-semibold">{{ $label }}@if ($required)<span aria-hidden="true"> *</span><span class="sr-only"> (required)</span>@endif @if ($optional)<span class="font-normal text-muted">(optional)</span>@endif</legend>
    <div @class(['gap-2', 'grid grid-cols-2 sm:grid-cols-4' => $columns === 4, 'grid grid-cols-3' => $columns === 3, 'flex flex-wrap' => ! $columns])>
        @foreach ($options as $value => $option)
            @php [$text, $small] = is_array($option) ? $option : [$option, null]; @endphp
            <label wire:key="{{ $id }}-{{ $value }}" class="cursor-pointer">
                <input type="radio" id="{{ $loop->first ? $id : $id.'-'.$value }}" name="{{ $id }}" value="{{ $value }}" {{ $attributes->except('class') }} aria-invalid="{{ $message ? 'true' : 'false' }}" class="peer sr-only">
                <span class="flex min-h-control flex-col items-center justify-center rounded-control border-[1.5px] border-line bg-surface px-3.5 py-1.5 text-center text-sm font-semibold peer-checked:border-brand peer-checked:bg-brand-soft peer-checked:text-brand-ink peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand">
                    {{ $text }}@if ($small)<span class="num text-[11px] font-normal text-muted">{{ $small }}</span>@endif
                </span>
            </label>
        @endforeach
    </div>
    @if ($message)
        <p id="{{ $id }}-error" class="mt-1.5 flex items-start gap-1.5 text-xs text-danger-ink"><x-ui.icon name="alert" class="size-4" /> {{ $message }}</p>
    @elseif ($hint)
        <p class="mt-1.5 text-xs text-muted">{{ $hint }}</p>
    @endif
</fieldset>

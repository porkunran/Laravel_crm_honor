@props(['label', 'name', 'options' => [], 'id' => null, 'placeholder' => null, 'hint' => null, 'required' => false, 'optional' => false, 'error' => null, 'value' => null])
@php
    $id ??= 'f-'.str_replace(['.', '_'], '-', $name);
    $invalid = $error || $errors->has($name);
    $describedBy = $invalid ? "{$id}-error" : ($hint ? "{$id}-hint" : null);
@endphp
<x-ui.field :$label :$id :$name :$hint :$required :$optional :$error {{ $attributes->only('class') }}>
    <div class="relative">
        <select id="{{ $id }}" name="{{ $name }}" @required($required) aria-invalid="{{ $invalid ? 'true' : 'false' }}" @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->except('class') }} class="control appearance-none pr-10">
            @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
            @foreach ($options as $optionValue => $optionLabel)
                <option value="{{ $optionValue }}" @selected($value !== null && (string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
            @endforeach
        </select>
        <x-ui.icon name="chevron-down" class="pointer-events-none absolute inset-y-0 right-3 my-auto size-4 text-muted" />
    </div>
</x-ui.field>

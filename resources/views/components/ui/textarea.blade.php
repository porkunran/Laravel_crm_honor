@props(['label', 'name', 'id' => null, 'rows' => 3, 'max' => null, 'hint' => null, 'required' => false, 'optional' => false, 'error' => null, 'value' => null])
@php
    $id ??= 'f-'.str_replace(['.', '_'], '-', $name);
    $invalid = $error || $errors->has($name);
    $describedBy = $invalid ? "{$id}-error" : ($hint ? "{$id}-hint" : null);
@endphp
<x-ui.field :$label :$id :$name :$hint :$required :$optional :$error {{ $attributes->only('class') }}>
    <div @if ($max) x-data="{ length: 0 }" x-init="$nextTick(() => length = $refs.area.value.length)" @endif>
        <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" @required($required) aria-invalid="{{ $invalid ? 'true' : 'false' }}" @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            @if ($max) x-ref="area" x-on:input="length = $el.value.length" @endif
            {{ $attributes->except('class') }} class="control h-auto resize-y py-2.5">{{ $value }}</textarea>
        @if ($max)
            <p class="num text-right text-xs text-muted" x-bind:class="length > {{ $max }} && 'font-semibold text-danger-ink'"><span x-text="length.toLocaleString('en-IN')">0</span> / {{ number_format($max) }}</p>
        @endif
    </div>
</x-ui.field>

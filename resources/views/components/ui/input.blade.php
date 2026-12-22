@props(['label', 'name', 'id' => null, 'type' => 'text', 'hint' => null, 'required' => false, 'optional' => false, 'prefix' => null, 'suffix' => null, 'error' => null])
@php
    $id ??= 'f-'.str_replace(['.', '_'], '-', $name);
    $invalid = $error || $errors->has($name);
    $describedBy = $invalid ? "{$id}-error" : ($hint ? "{$id}-hint" : null);
@endphp
<x-ui.field :$label :$id :$name :$hint :$required :$optional :$error {{ $attributes->only('class') }}>
    @if ($prefix || $suffix)
        <div @class(['flex h-control-lg overflow-hidden rounded-control border bg-surface focus-within:outline-2 focus-within:-outline-offset-1 focus-within:outline-brand', 'border-control' => ! $invalid, 'border-danger' => $invalid])>
            @if ($prefix)<span class="flex items-center bg-sunken px-3 text-[15px] font-semibold">{{ $prefix }}</span>@endif
            <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" @required($required) aria-invalid="{{ $invalid ? 'true' : 'false' }}" @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
                {{ $attributes->except('class') }} class="min-w-0 flex-1 bg-transparent px-3 text-[15px] text-ink outline-none">
            @if ($suffix)<span class="flex items-center px-3 text-[15px] font-semibold text-muted">{{ $suffix }}</span>@endif
        </div>
    @else
        <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" @required($required) aria-invalid="{{ $invalid ? 'true' : 'false' }}" @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->except('class') }} class="control">
    @endif
</x-ui.field>

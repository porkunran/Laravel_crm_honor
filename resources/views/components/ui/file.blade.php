{{-- File picker with upload progress. Bind with wire:model; $chosen is how many files are ready. --}}
@props(['label', 'name', 'id' => null, 'hint' => null, 'required' => false, 'optional' => false, 'chosen' => 0])
@php
    $id ??= 'f-'.str_replace(['.', '_'], '-', $name);
    $error = $errors->first($name) ?: $errors->first($name.'.*');
    $describedBy = $error ? "{$id}-error" : ($hint ? "{$id}-hint" : null);
@endphp
<x-ui.field :$label :$id :$name :$hint :$required :$optional :error="$error ?: null" {{ $attributes->only('class') }}>
    <div x-data="{ progress: null, failed: false }" x-on:livewire-upload-start="progress = 0; failed = false" x-on:livewire-upload-progress="progress = $event.detail.progress"
        x-on:livewire-upload-finish="progress = null" x-on:livewire-upload-cancel="progress = null" x-on:livewire-upload-error="progress = null; failed = true">
        <input id="{{ $id }}" name="{{ $name }}" type="file" aria-invalid="{{ $error ? 'true' : 'false' }}" @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif {{ $attributes->except('class') }}
            class="control flex items-center py-2 file:mr-3 file:min-h-8 file:rounded-lg file:border-0 file:bg-brand-soft file:px-3 file:text-[13px] file:font-semibold file:text-brand-ink">
        <p x-show="progress !== null" x-cloak class="num mt-1.5 text-xs text-muted" role="status">Uploading… <span x-text="progress"></span>%</p>
        <p x-show="failed" x-cloak role="alert" class="mt-1.5 text-xs text-danger-ink">The upload didn't finish. Check that the file is under 10 MB and try again.</p>
        @if ($chosen)<p x-show="progress === null" class="mt-1.5 text-xs text-success-ink">{{ $chosen === 1 ? 'File ready' : $chosen.' files ready' }}</p>@endif
    </div>
</x-ui.field>

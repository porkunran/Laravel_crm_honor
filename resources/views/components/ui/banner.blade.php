@props(['type' => 'info', 'icon' => null])
@php
    $icon ??= ['info' => 'info', 'success' => 'check', 'warning' => 'clock', 'danger' => 'alert', 'offline' => 'offline'][$type];
@endphp
<div role="{{ in_array($type, ['warning', 'danger'], true) ? 'alert' : 'status' }}" {{ $attributes->class([
    'flex items-center gap-2.5 rounded-control border px-3.5 py-3 text-[13px]',
    match ($type) {
        'success' => 'border-success-line bg-success-soft text-success-ink',
        'warning' => 'border-warning-line bg-warning-soft text-warning-ink',
        'danger' => 'border-danger-line bg-danger-soft text-danger-ink',
        'offline' => 'border-transparent bg-[#374151] text-white',
        default => 'border-brand-line bg-brand-soft text-brand-ink',
    },
]) }}>
    <x-ui.icon :name="$icon" class="size-4.5" />
    <div class="flex-1">{{ $slot }}</div>
    {{ $action ?? '' }}
</div>

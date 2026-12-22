@props(['colour' => 'neutral'])
@php $colour = $colour instanceof \App\Enums\BadgeColour ? $colour->value : ($colour ?: 'neutral'); @endphp
<span {{ $attributes->class([
    'inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold',
    match ($colour) {
        'brand' => 'bg-brand-soft text-brand-ink',
        'info' => 'bg-info-soft text-info-ink',
        'violet' => 'bg-violet-soft text-violet-ink',
        'success' => 'bg-success-soft text-success-ink',
        'warning' => 'bg-warning-soft text-warning-ink',
        'danger' => 'bg-danger-soft text-danger-ink',
        default => 'bg-sunken text-ink',
    },
]) }}>{{ $slot }}</span>

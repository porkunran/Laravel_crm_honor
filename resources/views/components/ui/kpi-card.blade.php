{{-- One number with its change against the previous period. $good says whether the change is an improvement. --}}
@props(['label', 'value', 'href', 'delta' => null, 'direction' => null, 'good' => null])
<a href="{{ $href }}" {{ $attributes->class('flex flex-col gap-1.5 rounded-card border border-line bg-surface p-4 shadow-card hover:border-brand-line') }}>
    <span class="text-xs font-medium text-muted">{{ $label }}</span>
    <span class="num text-2xl font-bold tracking-tight">{{ $value }}</span>
    @if ($delta)
        <span @class(['num text-xs font-semibold', 'text-success-ink' => $good === true, 'text-danger-ink' => $good === false, 'text-muted' => $good === null])>
            @if ($direction)<span aria-hidden="true">{{ $direction === 'up' ? '▲' : '▼' }}</span><span class="sr-only">{{ $direction === 'up' ? 'Up' : 'Down' }}</span>@endif
            {{ $delta }}
        </span>
    @endif
</a>

{{-- A pill that narrows a list. --}}
@props(['active' => false, 'count' => null, 'danger' => false])
<button type="button" aria-pressed="{{ $active ? 'true' : 'false' }}" {{ $attributes->class([
    'num inline-flex min-h-9 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full border px-3 text-[13px] pointer-coarse:min-h-control',
    'border-ink bg-ink font-semibold text-surface' => $active,
    'border-danger-line bg-danger-soft font-semibold text-danger-ink' => ! $active && $danger,
    'border-line bg-surface text-ink hover:bg-sunken' => ! $active && ! $danger,
]) }}>{{ $slot }}@if ($count !== null) <span>{{ $count }}</span>@endif</button>

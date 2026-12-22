@props(['name'])
<span aria-hidden="true" {{ $attributes->class('flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-soft text-sm font-semibold text-brand-ink') }}>{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>

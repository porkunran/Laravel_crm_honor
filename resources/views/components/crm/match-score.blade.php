@props(['score'])
<span role="img" {{ $attributes->class('num flex size-12 shrink-0 items-center justify-center rounded-full border-4 border-brand bg-brand-soft text-base font-bold text-brand-ink') }} aria-label="Score {{ $score }} out of 100">{{ $score }}</span>

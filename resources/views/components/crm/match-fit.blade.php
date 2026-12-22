{{-- How each criterion did, with what the unit type offers. --}}
@props(['match'])
@use(App\Enums\Fit)
@use(App\Enums\MatchCriterion)
<ul {{ $attributes->class('flex flex-wrap gap-1.5') }}>
    @foreach (MatchCriterion::cases() as $criterion)
        @php $fit = Fit::tryFrom($match->criteria[$criterion->value] ?? '') ?? Fit::Unknown; @endphp
        <li class="min-w-0"><x-ui.badge :colour="$fit->colour()" class="num max-w-full"><span aria-hidden="true">{{ $fit->mark() }}</span><span class="sr-only">{{ $criterion->label() }} {{ $fit->label() }}: </span><span class="truncate">{{ $fit === Fit::Unknown ? $criterion->label() : $criterion->offered($match->configuration) }}</span></x-ui.badge></li>
    @endforeach
</ul>

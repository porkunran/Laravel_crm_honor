@props(['title' => null, 'as' => 'section'])
<{{ $as }} {{ $attributes->class('rounded-card border border-line bg-surface p-4 shadow-card sm:p-5') }}>
    @if ($title)
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-semibold">{{ $title }}</h2>
            {{ $actions ?? '' }}
        </div>
    @endif
    {{ $slot }}
</{{ $as }}>

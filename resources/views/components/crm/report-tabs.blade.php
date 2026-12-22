{{-- Moves between the report pages; only those this person may open. --}}
@props(['current'])
@php
    $user = auth()->user();
    $tabs = array_filter(['reports' => 'Growth', 'reports.win-loss' => $user->can(\App\Enums\PermissionName::ViewTeam->value) ? 'Win / loss' : null, 'reports.marketing' => $user->can('viewAny', \App\Models\Campaign::class) ? 'Marketing' : null]);
@endphp
@if (count($tabs) > 1)
    <nav aria-label="Reports" class="-mx-4 flex gap-5 overflow-x-auto border-b border-line px-4 text-sm sm:mx-0 sm:px-0">
        @foreach ($tabs as $route => $label)<a href="{{ route($route) }}" @if ($route === $current) aria-current="page" @endif class="-mb-px flex min-h-control shrink-0 items-center border-b-2 border-transparent text-muted aria-[current=page]:border-brand aria-[current=page]:font-semibold aria-[current=page]:text-ink">{{ $label }}</a>@endforeach
    </nav>
@endif

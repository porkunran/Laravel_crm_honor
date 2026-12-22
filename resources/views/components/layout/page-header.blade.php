@props(['title', 'description' => null])
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-2xl font-bold tracking-tight">{{ $title }}</h1>
        @if ($description)<p class="mt-1 text-sm text-muted">{{ $description }}</p>@endif
    </div>
    @if ($slot->isNotEmpty())<div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>@endif
</div>

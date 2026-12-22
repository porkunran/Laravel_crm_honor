@props(['title', 'icon' => 'inbox'])
<div {{ $attributes->class('flex flex-col items-center gap-2 px-4 py-10 text-center') }}>
    <span class="flex size-12 items-center justify-center rounded-full bg-brand-soft text-brand-ink"><x-ui.icon :name="$icon" /></span>
    <p class="text-base font-semibold">{{ $title }}</p>
    <div class="max-w-sm text-sm text-muted">{{ $slot }}</div>
    @isset($action)<div class="mt-2">{{ $action }}</div>@endisset
</div>

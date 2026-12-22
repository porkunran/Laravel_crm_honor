<a href="{{ route('notifications') }}" wire:poll.30s="refresh" aria-label="Notifications, {{ $unread }} unread" class="relative flex size-control items-center justify-center rounded-control text-ink hover:bg-sunken">
    <x-ui.icon name="bell" />
    @if ($unread)<span aria-hidden="true" class="num absolute right-0.5 top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-[#b91c1c] px-1 text-[11px] font-bold text-white">{{ $unread > 99 ? '99+' : $unread }}</span>@endif
</a>

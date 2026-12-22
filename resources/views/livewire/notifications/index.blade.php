<div class="flex w-full max-w-2xl flex-col gap-4" wire:poll.30s>
    <x-layout.page-header title="Notifications">
        @if ($unread)<x-ui.button variant="ghost" wire:click="markAllRead">Mark all read</x-ui.button>@endif
    </x-layout.page-header>
    <div class="-mx-4 flex gap-2 overflow-x-auto px-4 py-0.5 sm:mx-0 sm:px-0">
        @foreach (\App\Livewire\Notifications\Index::FILTERS as $key => $label)<x-ui.filter-chip :active="$filter === $key" :count="$key === 'unread' ? $unread : null" wire:click="choose('{{ $key }}')">{{ $label }}</x-ui.filter-chip>@endforeach
    </div>
    @if ($notifications->isEmpty())
        <x-ui.card as="div"><x-ui.empty-state :title="$filter === 'unread' ? 'You are up to date' : 'No alerts here'" icon="bell">New leads, overdue follow-ups and bookings show here.</x-ui.empty-state></x-ui.card>
    @else
        <ul class="flex flex-col gap-2">
            @foreach ($notifications as $notification)
                @php $kind = \App\Enums\AlertKind::from($notification->data['kind']); @endphp
                <li wire:key="alert-{{ $notification->id }}">
                    <button type="button" wire:click="open('{{ $notification->id }}')" @class(['flex w-full items-start gap-3 rounded-card border p-3 text-left hover:border-brand', 'border-brand-line bg-surface' => ! $notification->read_at, 'border-line' => $notification->read_at])>
                        <x-ui.badge :colour="$kind->colour()" class="size-10 justify-center !px-0"><x-ui.icon :name="$kind->icon()" /></x-ui.badge>
                        <span class="min-w-0 flex-1">
                            <span class="flex justify-between gap-2"><span @class(['text-sm', 'font-bold' => ! $notification->read_at])>{{ $notification->data['title'] }}@unless ($notification->read_at)<span class="sr-only"> (unread)</span>@endunless</span><span class="num shrink-0 text-[11px] text-muted">{{ $notification->created_at->isToday() ? $notification->created_at->format('g:i a') : $notification->created_at->format('d/m/Y') }}</span></span>
                            <span class="mt-0.5 block text-[13px] text-muted">{{ $notification->data['body'] }}</span>
                        </span>
                    </button>
                </li>
            @endforeach
        </ul>
        {{ $notifications->links() }}
    @endif
    <p class="text-xs text-muted">Every alert stays here until you read it, and also goes to your email.</p>
</div>

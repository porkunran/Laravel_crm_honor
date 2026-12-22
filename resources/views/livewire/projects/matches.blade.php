@use(App\Queries\MatchInbox)
<div class="flex flex-col gap-4" wire:poll.30s>
    <dl class="grid grid-cols-4 overflow-hidden rounded-card border border-line bg-surface text-center shadow-card">
        @foreach (['matched' => 'Matched', 'contacted' => 'Contacted', 'converted' => 'New leads', 'booked' => 'Booked'] as $key => $label)
            <div class="flex flex-col-reverse border-r border-line px-1 py-3 last:border-r-0"><dt class="text-xs text-muted">{{ $label }}</dt><dd class="num text-xl font-bold">{{ $funnel[$key] }}</dd></div>
        @endforeach
    </dl>
    @if ($funnel['waiting'])
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="num text-[13px] font-semibold text-warning-ink">{{ $funnel['waiting'] }} not contacted yet @if ($funnel['late'])· {{ $funnel['late'] }} waiting more than {{ MatchInbox::WAIT_DAYS }} days @endif</p>
            <x-ui.button size="sm" variant="secondary" icon="whatsapp" wire:click="sendToAll" wire:confirm="Send project details to everyone not contacted yet? WhatsApp goes to those who agreed to it, email to the others." loading="sendToAll" loading-text="Sending…">Send details to all</x-ui.button>
        </div>
    @endif
    <div class="flex flex-wrap gap-2" role="group" aria-label="Match status">
        @foreach (MatchInbox::SHOW as $key => $label)<x-ui.filter-chip :active="$status === $key" :count="$counts[$key]" wire:click="choose('{{ $key }}')">{{ $label }}</x-ui.filter-chip>@endforeach
    </div>

    @if ($matches->isEmpty())
        <x-ui.card as="div"><x-ui.empty-state title="No matches here" icon="search">Earlier customers whose budget, location and size fit this project will show here.</x-ui.empty-state></x-ui.card>
    @else
        <ul class="grid gap-3 lg:grid-cols-2">@foreach ($matches as $match)<x-crm.match-card wire:key="match-{{ $match->id }}" :$match />@endforeach</ul>
        {{ $matches->links() }}
    @endif

    <livewire:matches.call-sheet wire:key="call-sheet" />
    <x-crm.match-dismiss :$open :$reasons :show-summary="$showErrorSummary" />
</div>

@use(App\Queries\MatchInbox)
<div class="flex flex-col gap-4" wire:poll.30s>
    <x-layout.page-header title="Matches" description="Past customers whose needs fit a project you are selling now">
        @if ($project && $counts['new'])
            <x-ui.button icon="whatsapp" wire:click="sendToAll" wire:confirm="Send project details to everyone on this list? WhatsApp goes to those who agreed to it, email to the others." loading="sendToAll" loading-text="Sending…">Send details to all {{ $counts['new'] }}</x-ui.button>
        @endif
    </x-layout.page-header>
    <div class="flex flex-wrap gap-2" role="group" aria-label="Match status">
        @foreach (MatchInbox::SHOW as $key => $label)<x-ui.filter-chip :active="$current === $key" :count="$counts[$key]" :danger="$key === 'check' && $counts['check'] > 0" wire:click="choose('{{ $key }}')">{{ $label }}</x-ui.filter-chip>@endforeach
    </div>
    @if (count($projects) > 1 || $people)
        <div class="grid gap-3 sm:max-w-xl sm:grid-cols-2">
            <x-ui.select label="Project" name="project" placeholder="All projects" :options="$projects" wire:model.live="project" />
            @if ($people)<x-ui.select label="Person" name="person" placeholder="Everyone" :options="$people" wire:model.live="person" />@endif
        </div>
    @endif

    @if ($matches->isEmpty())
        <x-ui.card as="div"><x-ui.empty-state title="No matches here" icon="star">{{ $current === 'new' ? 'When a project, price or customer changes, the CRM looks for past customers it fits and lists them here.' : 'Nothing with this status.' }}</x-ui.empty-state></x-ui.card>
    @else
        <ul class="grid gap-3 lg:grid-cols-2">@foreach ($matches as $match)<x-crm.match-card wire:key="match-{{ $match->id }}" :$match show-project />@endforeach</ul>
        {{ $matches->links() }}
    @endif

    <livewire:matches.call-sheet wire:key="call-sheet" />
    <x-crm.match-dismiss :$open :$reasons :show-summary="$showErrorSummary" />
</div>

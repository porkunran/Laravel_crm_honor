<x-ui.card title="Portal emails">
    <p class="mb-4 text-sm text-muted">Emails from {{ implode(', ', $portals) }} are read as leads. Other senders are ignored and listed under Ignored for 30 days. If a portal writes from another address, add it here.</p>
    @if ($senders)
        <ul class="mb-4 divide-y divide-line border-y border-line text-sm" aria-label="Extra senders">
            @foreach ($senders as $sender)<li wire:key="sender-{{ $sender['pattern'] }}" class="flex items-center gap-3"><span class="min-w-0 flex-1 truncate">{{ $sender['pattern'] }}</span><x-ui.badge>{{ $portals[$sender['portal']] ?? $sender['portal'] }}</x-ui.badge><x-ui.icon-button icon="x" :label="'Remove '.$sender['pattern']" wire:click="remove({{ \Illuminate\Support\Js::from($sender['pattern']) }})" /></li>@endforeach
        </ul>
    @endif
    <form wire:submit="add" novalidate class="flex flex-col gap-3 sm:flex-row sm:items-start">
        <x-ui.input label="Sender" name="pattern" class="sm:min-w-56 sm:flex-1" autocomplete="off" placeholder="alerts@portal.com or *@portal.com" wire:model="pattern" />
        <x-ui.select label="Read as" name="portal" class="sm:min-w-44" placeholder="Choose the portal" :options="$portals" wire:model="portal" />
        <x-ui.button type="submit" size="lg" variant="secondary" loading="add" class="sm:mt-6">Add sender</x-ui.button>
    </form>
</x-ui.card>

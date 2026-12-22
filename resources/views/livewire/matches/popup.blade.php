<div wire:poll.30s>
    @if ($project && $total)
        <div wire:key="popup-{{ $project->id }}" x-data="matchPopup" x-show="shown" x-cloak x-on:keydown.escape.window="if (shown) $wire.close()" class="fixed inset-0 z-40 flex items-end justify-center sm:items-center sm:p-6" role="dialog" aria-modal="true" aria-labelledby="popup-title">
            <div class="absolute inset-0 bg-black/50" x-on:click="$wire.close()"></div>
            <div x-trap.noscroll="shown" class="relative flex max-h-[92dvh] w-full flex-col rounded-t-sheet bg-surface shadow-pop sm:max-w-xl sm:rounded-card">
                <div class="flex items-start justify-between gap-3 border-b border-line py-3 pl-5 pr-2">
                    <div>
                        <h2 id="popup-title" class="text-lg font-bold">{{ $project->name }} fits {{ $total }} of your customers</h2>
                        <p class="text-[13px] text-muted">{{ implode(' · ', array_filter([$project->locality?->name, $total > $matches->count() ? 'best '.$matches->count().' shown' : null])) }}</p>
                    </div>
                    <x-ui.icon-button icon="x" label="Close" wire:click="close" />
                </div>
                <ul class="flex flex-col divide-y divide-line overflow-y-auto px-5">
                    @foreach ($matches as $match)
                        @php $customer = $match->customer; @endphp
                        <li wire:key="popup-{{ $match->id }}" class="flex flex-col gap-2.5 py-4">
                            <div class="flex items-center gap-3">
                                <x-crm.match-score :score="$match->score" />
                                <div class="min-w-0 flex-1"><p class="font-semibold">{{ $customer->name }}</p><p class="num text-[13px] text-muted">{{ $match->requirement->summary() ?: 'Requirement not complete' }}</p></div>
                            </div>
                            <x-crm.match-fit :$match />
                            <div class="flex flex-wrap gap-2">
                                <x-ui.button size="sm" icon="whatsapp" wire:click="send({{ $match->id }}, 'whatsapp')" loading="send({{ $match->id }}, 'whatsapp')" loading-text="Sending…" :aria-label="'WhatsApp '.$customer->name">WhatsApp</x-ui.button>
                                @if ($customer->email)<x-ui.button size="sm" variant="secondary" icon="mail" wire:click="send({{ $match->id }}, 'email')" loading="send({{ $match->id }}, 'email')" loading-text="Sending…" :aria-label="'Email '.$customer->name">Email</x-ui.button>@endif
                                <x-ui.button size="sm" variant="secondary" icon="phone" :href="'tel:'.$customer->primary_phone" :aria-label="'Call '.$customer->name">Call</x-ui.button>
                                <x-ui.button size="sm" variant="secondary" icon="plus" wire:click="convert({{ $match->id }})" loading="convert({{ $match->id }})" :aria-label="'New lead for '.$customer->name">New lead</x-ui.button>
                            </div>
                        </li>
                    @endforeach
                </ul>
                <div class="flex flex-col gap-2 border-t border-line p-4 pb-[max(1rem,env(safe-area-inset-bottom))] sm:flex-row sm:items-center">
                    @if ($total > 1)<x-ui.button wire:click="sendToAll" wire:confirm="Send project details to all {{ $total }}? WhatsApp goes to those who agreed to it, email to the others." loading="sendToAll" loading-text="Sending…">Send project details to all {{ $total }}</x-ui.button>@endif
                    <div class="flex flex-1 justify-between gap-2">
                        <x-ui.button variant="ghost" wire:click="later">Remind me tomorrow</x-ui.button>
                        <x-ui.button variant="ghost" :href="route('matches', ['project' => $project->id])">Open Matches</x-ui.button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

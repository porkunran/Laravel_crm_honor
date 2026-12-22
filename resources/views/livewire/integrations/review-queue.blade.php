<div id="review" class="scroll-mt-4" wire:poll.30s>
    <x-ui.card title="Review queue">
        <x-slot:actions><x-ui.segments label="Show" name="show" :options="['review' => 'To review ('.$waiting.')', 'ignored' => 'Ignored']" wire:model.live="show" /></x-slot:actions>
        @if ($events->isEmpty())
            <x-ui.empty-state :title="$show === 'ignored' ? 'Nothing ignored' : 'Nothing to review'" icon="check">{{ $show === 'ignored' ? 'Emails that are not leads are listed here for 30 days.' : 'Anything the CRM cannot read waits here, so no enquiry is lost.' }}</x-ui.empty-state>
        @else
            <ul class="divide-y divide-line">
                @foreach ($events as $item)
                    <li wire:key="review-{{ $item->id }}" class="flex flex-wrap items-center gap-x-3 gap-y-2 py-3">
                        <div class="min-w-0 flex-1 basis-60"><p class="truncate text-sm font-semibold">{{ $item->title ?: $item->integration->kind->label() }}</p>
                            <p class="text-[13px] text-warning-ink">{{ $item->problem }}</p>
                            <p class="num text-xs text-muted">{{ $item->integration->kind->label() }} · {{ $item->received_at->format('d/m/Y, g:i a') }}</p></div>
                        <x-ui.button size="sm" variant="secondary" wire:click="view({{ $item->id }})" :aria-label="'Open '.($item->title ?: 'this arrival')">Open</x-ui.button>
                    </li>
                @endforeach
            </ul>
            {{ $events->links() }}
        @endif
    </x-ui.card>

    <x-ui.slide-over title="Read and decide" id="review-event" wire:model="open">
        @if ($event)
            <x-crm.sheet-form :labels="\App\Livewire\Integrations\ReviewQueue::LABELS" :show="$showErrorSummary" save="Save as lead">
                <x-ui.banner type="warning">{{ $event->problem }}</x-ui.banner>
                @if ($preview->text !== '')
                    <div><p class="mb-1.5 text-[13px] font-semibold">What we received</p><pre tabindex="0" class="max-h-60 overflow-auto whitespace-pre-wrap break-words rounded-control bg-sunken p-3 font-sans text-[13px]">{{ $preview->text }}</pre></div>
                @endif
                <div class="flex flex-wrap gap-2">
                    @if ($event->payload !== null)<x-ui.button size="sm" variant="secondary" wire:click="tryAgain({{ $event->id }})" loading="tryAgain" loading-text="Reading…">Try again</x-ui.button>@endif
                    @if ($event->status === \App\Enums\EventStatus::Review)<x-ui.button size="sm" variant="ghost" wire:click="ignore({{ $event->id }})" wire:confirm="Leave this out? No lead is made.">Not a lead: leave out</x-ui.button>@endif
                </div>
                <p class="border-t border-line pt-4 text-sm font-semibold">Or save it as a lead</p>
                <x-ui.input label="Name" name="name" required autocomplete="off" wire:model="name" />
                <x-ui.input label="Mobile" name="mobile" type="tel" required autocomplete="off" wire:model="mobile" />
                <x-ui.input label="Email" name="email" type="email" optional autocomplete="off" wire:model="email" />
                <x-ui.select label="Source" name="source_id" required placeholder="Choose a source" :options="$sources" wire:model="source_id" />
                <x-ui.select label="Project" name="project_id" optional placeholder="Not known yet" :options="$projects" wire:model="project_id" />
                <x-ui.textarea label="Message" name="message" optional rows="3" :max="2000" wire:model="message" />
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>

<section aria-label="Activity" class="flex flex-col gap-4">
    @if ($leadCount > 1)
        <x-ui.segments label="History scope" name="scope" :options="[0 => 'This lead', 1 => 'All history · '.$leadCount.' leads']" wire:model.live.boolean="everything" />
    @endif
    <div class="-mx-4 flex gap-2 overflow-x-auto px-4 py-0.5 sm:mx-0 sm:flex-wrap sm:px-0">
        @foreach (\App\Enums\TimelineFilter::cases() as $option)
            <x-ui.filter-chip :active="$filter === $option->value" wire:click="$set('filter', '{{ $option->value }}')">{{ $option->label() }}</x-ui.filter-chip>
        @endforeach
    </div>

    @forelse ($days as $date => $activities)
        <div wire:key="day-{{ $date }}">
            <h3 class="mb-2 text-[11px] font-bold uppercase tracking-wider text-muted">{{ \App\Domain\Support\DateText::day($activities->first()->occurred_at) }}</h3>
            <ol>
                @foreach ($activities as $activity)
                    @php $earlier = $leadId && $activity->lead_id && $activity->lead_id !== $leadId; $colour = $earlier ? 'neutral' : $activity->type->colour()->value; @endphp
                    <li wire:key="activity-{{ $activity->id }}" @class(['flex gap-3', 'text-muted' => $earlier])>
                        <div class="flex flex-col items-center" aria-hidden="true">
                            <x-ui.badge :$colour class="size-8 justify-center !px-0"><x-ui.icon :name="$activity->type->icon()" class="size-4" /></x-ui.badge>
                            <span class="min-h-3 w-0.5 flex-1 bg-line"></span>
                        </div>
                        <div class="min-w-0 flex-1 pb-4 pt-1">
                            <p class="flex flex-wrap items-center gap-2"><span class="text-sm font-semibold">{{ $activity->title }}</span>@if ($activity->chip)<x-ui.badge :$colour>{{ $activity->chip }}</x-ui.badge>@endif</p>
                            @if ($activity->body)
                                <p x-data="{ all: false, long: false }" x-init="long = $refs.text.scrollHeight > $refs.text.clientHeight + 2" class="mt-0.5 text-[13px]">
                                    <span x-ref="text" x-bind:class="all || 'line-clamp-2'" class="line-clamp-2 whitespace-pre-line break-words">{{ $activity->body }}</span>
                                    <button type="button" x-show="long" x-cloak x-on:click="all = ! all" x-text="all ? 'Show less' : 'Show all'" class="min-h-9 font-semibold text-brand-ink"></button>
                                </p>
                            @endif
                            <p class="num mt-0.5 text-xs text-muted">{{ $activity->user->name ?? 'CRM' }} · {{ \App\Domain\Support\DateText::time($activity->occurred_at) }}@if ($activity->lead && (! $leadId || $earlier)) · {{ $activity->lead->code }} {{ $activity->lead->projectName() }}@endif</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    @empty
        <x-ui.empty-state title="Nothing here yet" icon="history">Calls, messages and changes appear here as they happen.</x-ui.empty-state>
    @endforelse

    @if ($hasMore)<x-ui.button variant="secondary" class="self-center" wire:click="more" loading="more" loading-text="Loading…">Show earlier</x-ui.button>@endif
</section>

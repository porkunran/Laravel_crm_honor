@use(App\Domain\Support\DateText)
<div class="flex flex-col gap-4" wire:poll.30s>
    <x-layout.page-header title="Follow-ups">
        <x-ui.segments label="Calendar view" name="view" :options="\App\Livewire\FollowUps\Index::VIEWS" wire:model.live="view" />
    </x-layout.page-header>
    @if ($people)<x-ui.select label="Person" name="person" class="sm:max-w-xs" placeholder="Everyone I can see" :options="$people" wire:model.live="person" />@endif

    <section aria-label="Calendar" class="rounded-card border border-line bg-surface p-2 shadow-card">
        <div class="flex items-center justify-between">
            <x-ui.icon-button icon="chevron-left" :label="$view === 'month' ? 'Previous month' : 'Previous week'" wire:click="shift(-1)" />
            <div class="flex items-center gap-2 text-sm font-semibold">{{ $view === 'month' ? $day->format('F Y') : $days->first()->format('d M').' – '.$days->last()->format('d M') }}
                @unless ($day->isToday())<x-ui.button size="sm" variant="ghost" wire:click="today">Today</x-ui.button>@endunless</div>
            <x-ui.icon-button icon="chevron-right" :label="$view === 'month' ? 'Next month' : 'Next week'" wire:click="shift(1)" />
        </div>
        <div @class(['grid grid-cols-7 gap-1', 'md:hidden' => $view === 'month'])>
            @foreach ($days as $date)
                @php $count = $counts[$date->toDateString()] ?? 0; $chosen = $view === 'list' && $date->isSameDay($day); @endphp
                <button type="button" wire:key="date-{{ $date->toDateString() }}" wire:click="pick('{{ $date->toDateString() }}')" aria-pressed="{{ $chosen ? 'true' : 'false' }}" aria-label="{{ $date->format('l j F') }}, {{ $count }} open"
                    @class(['flex min-h-14 flex-col items-center gap-0.5 rounded-control py-1.5 hover:bg-sunken aria-pressed:bg-brand aria-pressed:text-on-brand', 'ring-1 ring-inset ring-brand' => $date->isToday() && ! $chosen, 'text-muted' => $view === 'month' && $date->month !== $day->month])>
                    @if ($view !== 'month' || $loop->index < 7)<span class="text-[11px]">{{ $date->format('D') }}</span>@endif
                    <span class="num text-base font-bold">{{ $date->day }}</span>
                    @if ($count)<span @class(['num min-w-5 rounded-full px-1 text-center text-[11px] font-bold', 'bg-surface text-brand-ink' => $chosen, 'bg-danger-soft text-danger-ink' => ! $chosen && $date->endOfDay()->isPast(), 'bg-brand-soft text-brand-ink' => ! $chosen && ! $date->endOfDay()->isPast()])>{{ $count }}</span>@endif
                </button>
            @endforeach
        </div>
        @if ($view === 'month')
            {{-- Desktop: a month to drag follow-ups around in. --}}
            <div class="mt-1 hidden md:block" x-data="{ dragged: null, over: null }">
                <div class="grid grid-cols-7 border-y border-line text-center text-xs font-semibold text-muted" aria-hidden="true">@foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $name)<span class="py-2">{{ $name }}</span>@endforeach</div>
                <div class="grid grid-cols-7">
                    @foreach ($days as $date)
                        @php $iso = $date->toDateString(); $count = $counts[$iso] ?? 0; $shown = $byDay->get($iso, collect()); @endphp
                        <div wire:key="cell-{{ $iso }}" @class(['flex min-h-28 min-w-0 flex-col gap-1 border-b border-r border-line p-1.5 [&:nth-child(7n)]:border-r-0', 'bg-canvas' => $date->month !== $day->month]) x-bind:class="over === '{{ $iso }}' && 'outline-2 -outline-offset-2 outline-brand'"
                            x-on:dragover.prevent="over = '{{ $iso }}'" x-on:dragleave="over = null" x-on:drop.prevent="over = null; if (dragged) $wire.moveTo(dragged, '{{ $iso }}'); dragged = null">
                            <button type="button" wire:click="pick('{{ $iso }}')" aria-label="{{ $date->format('l j F') }}, {{ $count }} open" @class(['num flex size-8 items-center justify-center self-start rounded-full text-[13px] font-semibold hover:bg-sunken', 'ring-1 ring-inset ring-brand' => $date->isToday(), 'text-muted' => $date->month !== $day->month])>{{ $date->day }}</button>
                            @foreach ($shown as $followUp)
                                <button type="button" wire:key="chip-{{ $followUp->id }}" draggable="true" x-on:dragstart="dragged = {{ $followUp->id }}; $event.dataTransfer.effectAllowed = 'move'" x-on:dragend="dragged = null" x-on:click="$dispatch('open-follow-up-move', { lead: {{ $followUp->lead_id }} })" title="{{ $followUp->title }}"
                                    @class(['num cursor-grab truncate rounded-md px-1.5 py-1 text-left text-xs font-semibold', 'bg-danger-soft text-danger-ink' => $followUp->isOverdue(), 'bg-brand-soft text-brand-ink' => ! $followUp->isOverdue()])>{{ DateText::time($followUp->due_at) }} {{ $followUp->customer->name }}<span class="sr-only">{{ $followUp->isOverdue() ? ', late' : '' }}. Move</span></button>
                            @endforeach
                            @if ($count > $shown->count())<button type="button" wire:click="pick('{{ $iso }}')" class="num min-h-6 text-left text-xs font-semibold text-brand-ink underline underline-offset-2">+{{ $count - $shown->count() }} more</button>@endif
                        </div>
                    @endforeach
                </div>
                <p class="px-1.5 pt-2 text-xs text-muted">Drag a follow-up to another day to move it. It keeps its time. Click it to choose another time.</p>
            </div>
        @endif
    </section>

    @if ($overdue->isNotEmpty())
        <section class="flex flex-col gap-2">
            <h2 class="num text-[13px] font-bold uppercase tracking-wide text-danger-ink">Overdue · {{ $overdue->count() }}</h2>
            <ul class="flex flex-col gap-2">@foreach ($overdue as $followUp)<x-crm.follow-up-row wire:key="late-{{ $followUp->id }}" :$followUp :show-person="(bool) $people" />@endforeach</ul>
        </section>
    @endif

    @if ($view === 'list')
        <section class="flex flex-col gap-2">
            <h2 class="num text-[13px] font-bold uppercase tracking-wide text-brand-ink">{{ DateText::day($day) }} · {{ $due->count() }}</h2>
            <ul class="flex flex-col gap-2">
                @forelse ($due as $followUp)<x-crm.follow-up-row wire:key="due-{{ $followUp->id }}" :$followUp :show-person="(bool) $people" />
                @empty<li class="rounded-card border border-line bg-surface"><x-ui.empty-state :title="$day->isToday() ? 'Nothing more today' : 'Nothing planned'" icon="check">Follow-ups for this day show here.</x-ui.empty-state></li>@endforelse
            </ul>
        </section>
        @if ($done->isNotEmpty())
            <section class="flex flex-col gap-2">
                <h2 class="num text-[13px] font-bold uppercase tracking-wide text-success-ink">Done · {{ $done->count() }}</h2>
                <ul class="flex flex-col gap-2">@foreach ($done as $followUp)<x-crm.follow-up-row wire:key="done-{{ $followUp->id }}" :$followUp :show-person="(bool) $people" />@endforeach</ul>
            </section>
        @endif
    @elseif ($view === 'week')
        @forelse ($due->groupBy(fn ($followUp) => $followUp->due_at->toDateString()) as $date => $items)
            <section wire:key="week-{{ $date }}" class="flex flex-col gap-2">
                <h2 class="num text-[13px] font-bold uppercase tracking-wide text-brand-ink">{{ $items->first()->due_at->format('D, d/m') }} · {{ $items->count() }}</h2>
                <ul class="flex flex-col gap-2">@foreach ($items as $followUp)<x-crm.follow-up-row wire:key="week-{{ $followUp->id }}" :$followUp :show-person="(bool) $people" />@endforeach</ul>
            </section>
        @empty
            <x-ui.card as="div"><x-ui.empty-state title="Nothing planned this week" icon="calendar">Pick another week above.</x-ui.empty-state></x-ui.card>
        @endforelse
    @endif

    <x-crm.add-lead />
    <x-crm.sheets />
</div>

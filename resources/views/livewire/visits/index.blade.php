@use(App\Domain\Support\DateText)
@use(App\Enums\VisitStatus)
@php $chip = fn ($visit) => ['scheduled' => 'bg-brand-soft text-brand-ink', 'done' => 'bg-success-soft text-success-ink', 'no_show' => 'bg-danger-soft text-danger-ink', 'cancelled' => 'bg-sunken text-muted line-through'][$visit->status->value]; @endphp
<div class="flex flex-col gap-4" wire:poll.30s>
    <x-layout.page-header title="Site visits">
        <x-ui.segments label="View" name="view" :options="\App\Livewire\Visits\Index::VIEWS" wire:model.live="view" />
        <x-ui.button icon="plus" x-on:click="$dispatch('plan-visit')">Plan visit</x-ui.button>
    </x-layout.page-header>

    <div class="flex flex-wrap items-center gap-2">
        <div class="flex items-center max-sm:w-full max-sm:justify-between">
            <x-ui.icon-button icon="chevron-left" label="Previous month" wire:click="shift(-1)" />
            <h2 class="min-w-36 text-center text-sm font-semibold" aria-live="polite">{{ $day->format('F Y') }}</h2>
            <x-ui.icon-button icon="chevron-right" label="Next month" wire:click="shift(1)" />
            @unless ($day->isToday())<x-ui.button size="sm" variant="ghost" wire:click="today">Today</x-ui.button>@endunless
        </div>
        <div class="flex flex-1 flex-wrap gap-2 sm:justify-end">
            <label class="flex-1 sm:max-w-52"><span class="sr-only">Project</span><select wire:model.live="project" class="control"><option value="">All projects</option>@foreach ($projects as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
            @if ($people)<label class="flex-1 sm:max-w-52"><span class="sr-only">Executive</span><select wire:model.live="person" class="control"><option value="">Every executive</option>@foreach ($people as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>@endif
            @if ($exportUrl && $view === 'table')<x-ui.button variant="secondary" icon="download" :href="$exportUrl">CSV</x-ui.button>@endif
        </div>
    </div>

    <dl class="num flex flex-wrap gap-x-5 gap-y-1 text-[13px]" aria-label="This month">
        @foreach (['Upcoming' => $summary['upcoming'], 'Done' => $summary['done'], 'No-show' => $summary['no_show'], 'Cancelled' => $summary['cancelled'], 'Show rate' => $summary['rate'] === null ? '–' : $summary['rate'].'%'] as $label => $value)<div class="flex gap-1.5"><dt class="text-muted">{{ $label }}</dt><dd class="font-bold">{{ $value }}</dd></div>@endforeach
    </dl>

    @if ($waiting->isNotEmpty())
        <section class="flex flex-col gap-2"><h2 class="num text-[13px] font-bold uppercase tracking-wide text-warning-ink">What happened? · {{ $waiting->count() }}</h2>
            <ul class="flex flex-col gap-2">@foreach ($waiting as $visit)<x-crm.visit-row wire:key="waiting-{{ $visit->id }}" :$visit show-date :show-person="(bool) $people" />@endforeach</ul></section>
    @endif

    @if ($rows === null)
        {{-- Desktop: a month to drag visits around in. --}}
        <section aria-label="Calendar" class="hidden overflow-hidden rounded-card border border-line bg-surface shadow-card md:block" x-data="{ dragged: null, over: null }">
            <div class="grid grid-cols-7 border-b border-line text-center text-xs font-semibold text-muted" aria-hidden="true">@foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $name)<span class="py-2">{{ $name }}</span>@endforeach</div>
            <div class="grid grid-cols-7">
                @foreach ($days as $date)
                    @php $iso = $date->toDateString(); $visits = $byDay->get($iso, collect()); @endphp
                    <div wire:key="day-{{ $iso }}" @class(['flex min-h-28 min-w-0 flex-col gap-1 border-b border-r border-line p-1.5 [&:nth-child(7n)]:border-r-0', 'bg-canvas' => $date->month !== $day->month]) x-bind:class="over === '{{ $iso }}' && 'outline-2 -outline-offset-2 outline-brand'"
                        x-on:dragover.prevent="over = '{{ $iso }}'" x-on:dragleave="over = null" x-on:drop.prevent="over = null; if (dragged) $wire.moveTo(dragged, '{{ $iso }}'); dragged = null">
                        <div class="flex items-center justify-between">
                            <button type="button" wire:click="pick('{{ $iso }}')" aria-pressed="{{ $date->isSameDay($day) ? 'true' : 'false' }}" aria-label="{{ $date->format('l j F') }}, {{ $visits->count() }} {{ $visits->count() === 1 ? 'visit' : 'visits' }}" @class(['num flex size-8 items-center justify-center rounded-full text-[13px] font-semibold hover:bg-sunken aria-pressed:bg-brand aria-pressed:text-on-brand', 'ring-1 ring-inset ring-brand' => $date->isToday(), 'text-muted' => $date->month !== $day->month])>{{ $date->day }}</button>
                            @if ($date->endOfDay()->isFuture())<button type="button" x-on:click="$dispatch('plan-visit', { date: '{{ $iso }}' })" aria-label="Plan a visit on {{ $date->format('j F') }}" class="flex size-8 items-center justify-center rounded-lg text-muted hover:bg-sunken hover:text-ink"><x-ui.icon name="plus" class="size-4" /></button>@endif
                        </div>
                        @foreach ($visits->take(3) as $visit)
                            @if ($visit->isOpen())<button type="button" wire:key="chip-{{ $visit->id }}" draggable="true" x-on:dragstart="dragged = {{ $visit->id }}; $event.dataTransfer.effectAllowed = 'move'" x-on:click="$dispatch('open-visit', { lead: {{ $visit->lead_id }} })" class="num truncate rounded-md px-1.5 py-1 text-left text-xs font-semibold {{ $chip($visit) }} cursor-grab">{{ DateText::time($visit->scheduled_at) }} {{ $visit->customer->name }}</button>
                            @else<a wire:key="chip-{{ $visit->id }}" href="{{ route('leads.show', $visit->lead_id) }}" class="num truncate rounded-md px-1.5 py-1 text-xs font-semibold {{ $chip($visit) }}">{{ DateText::time($visit->scheduled_at) }} {{ $visit->customer->name }}<span class="sr-only">, {{ $visit->status->label() }}</span></a>@endif
                        @endforeach
                        @if ($visits->count() > 3)<button type="button" wire:click="pick('{{ $iso }}')" class="num min-h-6 text-left text-xs font-semibold text-brand-ink underline underline-offset-2">+{{ $visits->count() - 3 }} more</button>@endif
                    </div>
                @endforeach
            </div>
        </section>
        <p class="hidden text-xs text-muted md:block">Drag a visit to another day to move it. The customer is told the new date by email.</p>

        {{-- Phones: one week and the chosen day. --}}
        <section aria-label="Week" class="flex items-center rounded-card border border-line bg-surface p-1 shadow-card md:hidden">
            <button type="button" wire:click="shiftWeek(-1)" aria-label="Previous week" class="flex h-14 w-7 shrink-0 items-center justify-center text-muted"><x-ui.icon name="chevron-left" class="size-4" /></button>
            <div class="grid flex-1 grid-cols-7">
                @foreach (range(0, 6) as $offset)
                    @php $date = $day->startOfWeek()->addDays($offset); $count = $byDay->get($date->toDateString(), collect())->count(); @endphp
                    <button type="button" wire:key="week-{{ $date->toDateString() }}" wire:click="pick('{{ $date->toDateString() }}')" aria-pressed="{{ $date->isSameDay($day) ? 'true' : 'false' }}" aria-label="{{ $date->format('l j F') }}, {{ $count }} {{ $count === 1 ? 'visit' : 'visits' }}" class="num flex min-h-14 flex-col items-center gap-0.5 rounded-control py-1.5 aria-pressed:bg-brand aria-pressed:text-on-brand"><span class="text-[11px]">{{ $date->format('D') }}</span><span class="text-base font-bold">{{ $date->day }}</span><span @class(['size-1.5 rounded-full', 'bg-current' => $count])></span></button>
                @endforeach
            </div>
            <button type="button" wire:click="shiftWeek(1)" aria-label="Next week" class="flex h-14 w-7 shrink-0 items-center justify-center text-muted"><x-ui.icon name="chevron-right" class="size-4" /></button>
        </section>

        @php $chosen = $byDay->get($day->toDateString(), collect()); @endphp
        <section class="flex flex-col gap-2">
            <h2 class="num text-[13px] font-bold uppercase tracking-wide text-brand-ink">{{ DateText::day($day) }} · {{ $chosen->count() }}</h2>
            <ul class="flex flex-col gap-2">
                @forelse ($chosen as $visit)<x-crm.visit-row wire:key="chosen-{{ $visit->id }}" :$visit :show-person="(bool) $people" />
                @empty<li class="rounded-card border border-line bg-surface"><x-ui.empty-state title="No visits this day" icon="calendar">Plan one and it shows here.@unless ($day->endOfDay()->isPast())<x-slot:action><x-ui.button variant="secondary" x-on:click="$dispatch('plan-visit', { date: '{{ $day->toDateString() }}' })">Plan a visit</x-ui.button></x-slot:action> @endunless</x-ui.empty-state></li>@endforelse
            </ul>
        </section>
    @elseif ($rows->isEmpty())
        <x-ui.card as="div"><x-ui.empty-state title="No visits this month" icon="calendar">Choose another month or filter.</x-ui.empty-state></x-ui.card>
    @else
        <ul class="flex flex-col gap-2 md:hidden">@foreach ($rows as $visit)<x-crm.visit-row wire:key="card-{{ $visit->id }}" :$visit show-date :show-person="(bool) $people" />@endforeach</ul>
        <x-ui.table label="Site visits" class="hidden md:block" :columns="['Date', 'Time', 'Customer', 'Project', 'Executive', 'People', 'Travel', 'Status', '']">
            @foreach ($rows as $visit)
                <tr wire:key="row-{{ $visit->id }}" class="num"><td class="whitespace-nowrap">{{ $visit->scheduled_at->format('d/m/Y') }}</td><td class="whitespace-nowrap">{{ DateText::time($visit->scheduled_at) }}</td><td><a href="{{ route('leads.show', $visit->lead_id) }}" class="font-semibold hover:underline">{{ $visit->customer->name }}</a></td>
                    <td>{{ $visit->projectName() }}</td><td>{{ $visit->assignee->name ?? 'Nobody' }}</td><td>{{ $visit->visitors }}</td><td class="whitespace-nowrap">{{ $visit->pickup->label() }}</td>
                    <td><x-ui.badge :colour="$visit->status->colour()">{{ $visit->isOpen() && $visit->confirmed_at ? 'Confirmed' : $visit->status->label() }}</x-ui.badge>@if ($visit->feedback)<span class="mt-1 block text-xs text-muted">{{ $visit->feedback->interest->label() }}</span>@endif</td>
                    <td class="text-right">@if ($visit->isOpen())<x-ui.button size="sm" variant="secondary" :aria-label="'Open visit: '.$visit->customer->name" x-on:click="$dispatch('open-visit', { lead: {{ $visit->lead_id }} })">{{ $visit->needsFeedback() ? 'Feedback' : 'Open' }}</x-ui.button>@endif</td></tr>
            @endforeach
        </x-ui.table>
        {{ $rows->links() }}
    @endif

    <x-crm.sheets />
</div>

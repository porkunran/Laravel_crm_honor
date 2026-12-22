<div class="flex flex-col gap-4" @unless ($selecting || $filtersOpen) wire:poll.30s @endunless>
    <x-layout.page-header title="Leads">
        @if ($isManager && ! $selecting)<x-ui.button variant="secondary" icon="users" wire:click="startSelecting">Reassign</x-ui.button>@endif
        @if ($mayImport)<x-ui.button variant="secondary" icon="download" :href="route('imports')" class="max-sm:hidden">Import</x-ui.button>@endif
        <x-ui.button variant="secondary" icon="filter" x-on:click="$wire.filtersOpen = true">Filters @if ($activeFilters)<span class="num rounded-full bg-brand px-1.5 text-[11px] text-on-brand">{{ $activeFilters }}</span><span class="sr-only">applied</span>@endif</x-ui.button>
    </x-layout.page-header>

    @if ($arrived)
        <x-ui.banner icon="bell"><b class="num">{{ array_sum($arrived) }} new {{ array_sum($arrived) === 1 ? 'lead' : 'leads' }}</b> since you opened this list: {{ collect($arrived)->map(fn ($total, $name) => "{$total} from {$name}")->implode(', ') }}
            <x-slot:action><x-ui.button size="sm" wire:click="seeNew">Show</x-ui.button></x-slot:action></x-ui.banner>
    @endif

    <label class="relative block">
        <span class="sr-only">Search leads</span>
        <x-ui.icon name="search" class="pointer-events-none absolute inset-y-0 left-3.5 my-auto size-4.5 text-muted" />
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Name, mobile or lead ID" autocomplete="off" class="control pl-11">
    </label>

    <div class="-mx-4 flex gap-2 overflow-x-auto px-4 py-0.5 sm:mx-0 sm:flex-wrap sm:px-0">
        @foreach ($chips as $chip => $label)
            <x-ui.filter-chip wire:key="chip-{{ $chip }}" :active="$show === $chip" :count="$counts[$chip]" :danger="in_array($chip, ['overdue', 'late'], true) && $counts[$chip] > 0" wire:click="choose('{{ $chip }}')">{{ $label }}</x-ui.filter-chip>
        @endforeach
        @foreach ($savedFilters as $saved)
            <x-ui.filter-chip wire:key="saved-{{ $saved->id }}" wire:click="applyFilter({{ $saved->id }})"><x-ui.icon name="star" class="size-3.5" />{{ $saved->name }}</x-ui.filter-chip>
        @endforeach
    </div>

    <p class="num text-xs text-muted">{{ $leads->total() }} {{ $leads->total() === 1 ? 'lead' : 'leads' }} · {{ $show === 'closed' ? 'last closed first' : 'sorted by next follow-up' }}
        @if ($activeFilters)· <button type="button" wire:click="clearFilters" class="min-h-9 font-semibold text-brand-ink underline underline-offset-2">Clear filters</button>@endif</p>

    @if ($selecting)
        @php $onPage = $leads->getCollection()->filter->isOpen()->modelKeys(); @endphp
        <div class="sticky top-2 z-20 flex flex-wrap items-center gap-2 rounded-card border border-brand-line bg-surface p-3 shadow-pop" role="region" aria-label="Reassign leads">
            <p class="num mr-auto text-sm font-semibold" aria-live="polite">{{ count($selected) }} selected</p>
            @if ($onPage)<x-ui.button size="sm" variant="secondary" wire:click="selectPage({{ json_encode($onPage) }})">{{ array_diff($onPage, $selected) ? 'Select this page' : 'Clear this page' }}</x-ui.button>@endif
            <x-ui.button size="sm" variant="secondary" x-on:click="$dispatch('open-reassign', { leads: [] })">Everything of one person</x-ui.button>
            @if ($selected)<x-ui.button size="sm" x-on:click="$dispatch('open-reassign', { leads: $wire.selected })">Give to…</x-ui.button>@endif
            <x-ui.button size="sm" variant="ghost" wire:click="stopSelecting">Cancel</x-ui.button>
        </div>
    @endif

    @if ($leads->isEmpty())
        <x-ui.card as="div">
            @if ($search !== '' || $activeFilters || $show !== 'all')
                <x-ui.empty-state title="No leads match" icon="search">Try another spelling, chip or filter.</x-ui.empty-state>
            @else
                <x-ui.empty-state title="No open leads yet">Add the first enquiry and it will show here with its next follow-up.
                    <x-slot:action><x-ui.button icon="plus" :href="route('leads.create')">Add lead</x-ui.button></x-slot:action></x-ui.empty-state>
            @endif
        </x-ui.card>
    @else
        @php $staleDays = app(\App\Domain\Support\Settings::class)->integer('leads.stale_days'); @endphp
        <ul class="flex flex-col gap-3 md:hidden">
            @foreach ($leads as $lead)<li wire:key="card-{{ $lead->id }}" class="flex items-center gap-1">@if ($selecting && $lead->isOpen())<label class="flex size-control shrink-0 cursor-pointer items-center justify-center"><input type="checkbox" value="{{ $lead->id }}" wire:model.live="selected" aria-label="Select {{ $lead->customer->name }}, {{ $lead->code }}" class="size-5 accent-brand"></label>@endif<x-crm.lead-card class="min-w-0 flex-1" :$lead :stale="$lead->isStale($staleDays)" :show-owner="$isManager" /></li>@endforeach
        </ul>
        <x-ui.table label="Leads" class="hidden md:block" :columns="array_filter([$selecting ? 'Select' : null, 'Customer', 'Need', 'Stage', 'Source', $isManager ? 'Owner' : null, $show === 'closed' ? 'Closed' : 'Next follow-up'])">
            @foreach ($leads as $lead)
                <tr wire:key="row-{{ $lead->id }}" class="relative hover:bg-sunken">
                    @if ($selecting)<td class="w-12">@if ($lead->isOpen())<label class="relative z-10 flex min-h-control cursor-pointer items-center"><input type="checkbox" value="{{ $lead->id }}" wire:model.live="selected" aria-label="Select {{ $lead->customer->name }}, {{ $lead->code }}" class="size-5 accent-brand"></label>@endif</td>@endif
                    <td><a href="{{ route('leads.show', $lead) }}" class="font-semibold after:absolute after:inset-0">{{ $lead->customer->name }}</a><span class="num block text-xs text-muted">{{ $lead->code }} · {{ \App\Domain\Support\PhoneNumber::display($lead->customer->primary_phone) }}</span></td>
                    <td>{{ $lead->projectName() }}<span class="num block text-xs text-muted">{{ $lead->requirement?->summary() }}</span></td>
                    <td><span class="flex flex-wrap gap-1"><x-crm.lead-badges :$lead :stale="$lead->isStale($staleDays)" /></span></td>
                    <td><span class="whitespace-nowrap">{{ $lead->source->name }}</span>@if ($lead->form_name)<span class="block max-w-44 truncate text-xs text-muted" title="{{ $lead->form_name }}">{{ $lead->form_name }}</span>@endif</td>
                    @if ($isManager)<td>{{ $lead->owner->name ?? 'No owner' }}</td>@endif
                    <td>@if ($lead->isOpen())<x-crm.due :follow-up="$lead->nextFollowUp" /><span class="block text-xs text-muted">{{ $lead->nextFollowUp?->title }}</span>@else<span class="num">{{ $lead->closed_at->format('d/m/Y') }}</span><span class="block text-xs text-muted">{{ $lead->closeReason() }}</span>@endif</td>
                </tr>
            @endforeach
        </x-ui.table>
        {{ $leads->links() }}
    @endif

    <x-crm.add-lead />
    @if ($isManager)<livewire:leads.reassign-sheet />@endif

    <x-ui.slide-over title="Filters" id="lead-filters" wire:model="filtersOpen">
        <div class="flex flex-1 flex-col gap-4 overflow-y-auto p-5">
            <x-ui.select label="Stage" name="stage" placeholder="Any stage" :options="$options['stages']" wire:model.live="stage" />
            <x-ui.select label="Call status" name="status" placeholder="Any call status" :options="$options['statuses']" wire:model.live="status" />
            <x-ui.select label="Project" name="project" placeholder="All projects" :options="$options['projects']" wire:model.live="project" />
            <x-ui.select label="Source" name="source" placeholder="All sources" :options="$options['sources']" wire:model.live="source" />
            @if ($isManager)<x-ui.select label="Owner" name="owner" placeholder="Everyone" :options="$options['people']" wire:model.live="owner" />@endif
            <x-ui.select label="Priority" name="priority" placeholder="Any priority" :options="['high' => 'High priority only']" wire:model.live="priority" />
            <x-crm.custom-filters :fields="$customFields" :$custom />
            <form wire:submit="saveFilter" class="flex items-end gap-2 border-t border-line pt-4">
                <x-ui.input label="Save these filters as" name="filterName" class="flex-1" wire:model="filterName" autocomplete="off" placeholder="e.g. OMR hot leads" />
                <x-ui.button type="submit" size="lg" variant="secondary" loading="saveFilter">Save</x-ui.button>
            </form>
            @if ($savedFilters->isNotEmpty())
                <ul class="divide-y divide-line text-sm" aria-label="Saved filters">
                    @foreach ($savedFilters as $saved)<li wire:key="manage-{{ $saved->id }}" class="flex items-center justify-between">{{ $saved->name }}<x-ui.icon-button icon="x" :label="'Remove saved filter '.$saved->name" wire:click="deleteFilter({{ $saved->id }})" /></li>@endforeach
                </ul>
            @endif
        </div>
        <div class="flex gap-2.5 border-t border-line p-4">
            <x-ui.button size="lg" variant="secondary" class="flex-1" wire:click="clearFilters">Clear</x-ui.button>
            <x-ui.button size="lg" class="flex-[2]" x-on:click="close()">Show {{ $leads->total() }} {{ $leads->total() === 1 ? 'lead' : 'leads' }}</x-ui.button>
        </div>
    </x-ui.slide-over>
</div>

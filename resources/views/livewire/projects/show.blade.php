@use(App\Enums\UnitStatus)
@use(App\Domain\Support\Money)
@php $labels = ['enquiries' => $enquiryCount, 'matches' => $matchCount]; @endphp
<div class="flex flex-col gap-4">
    <header class="overflow-hidden rounded-card border border-line bg-surface shadow-card sm:flex">
        <x-crm.project-photo :$project class="h-36 w-full sm:h-auto sm:min-h-36 sm:w-56" />
        <div class="flex min-w-0 flex-1 flex-col gap-2 p-4 sm:p-5">
            <div class="flex flex-wrap items-center gap-2"><h1 class="text-xl font-bold">{{ $project->name }}</h1><x-crm.project-status :$project /></div>
            <p class="num text-[13px] text-muted">{{ implode(' · ', array_filter([$project->locality?->name, $project->towers->count() ? $project->towers->count().' '.Str::plural('tower', $project->towers->count()) : null, $total ? $total.' '.Str::plural('unit', $total) : null, $project->possession_on ? 'possession '.$project->possession_on->format('M Y') : null])) }}</p>
            @if ($mayManage)
                <div class="mt-auto flex flex-wrap gap-2 pt-1">
                    <x-ui.button size="sm" variant="secondary" icon="edit" :href="route('projects.setup', $project)">{{ $project->is_draft ? 'Continue setup' : 'Edit project' }}</x-ui.button>
                    @if ($project->configurations->isNotEmpty())<x-ui.button size="sm" variant="secondary" icon="rupee" x-on:click="$dispatch('open-prices', { project: {{ $project->id }} })">Change prices</x-ui.button>@endif
                </div>
            @endif
        </div>
    </header>

    <div class="grid grid-cols-3 gap-2 sm:gap-3">
        <x-ui.kpi-card label="Available" :value="$total ? $counts['available'].' of '.$total : '–'" :href="route('projects.show', ['project' => $project, 'tab' => 'units'])" class="max-sm:p-3 max-sm:[&_.text-2xl]:text-lg" />
        <x-ui.kpi-card label="Enquiries" :value="$enquiryCount" :href="route('projects.show', ['project' => $project, 'tab' => 'enquiries'])" class="max-sm:p-3 max-sm:[&_.text-2xl]:text-lg" />
        <x-ui.kpi-card label="Matches" :value="$matchCount" :href="route('projects.show', ['project' => $project, 'tab' => 'matches'])" class="max-sm:p-3 max-sm:[&_.text-2xl]:text-lg" />
    </div>

    <div role="group" aria-label="Project sections" class="-mx-4 flex gap-5 overflow-x-auto border-b border-line px-4 text-sm sm:mx-0 sm:px-0">
        @foreach (\App\Livewire\Projects\Show::TABS as $key => $label)
            <button type="button" wire:click="$set('tab', '{{ $key }}')" aria-pressed="{{ $current === $key ? 'true' : 'false' }}" class="-mb-px min-h-control shrink-0 border-b-2 border-transparent text-muted aria-pressed:border-brand aria-pressed:font-semibold aria-pressed:text-ink">{{ $label }}@isset($labels[$key]) <span class="num">{{ $labels[$key] }}</span>@endisset</button>
        @endforeach
    </div>

    @if ($current === 'overview')
        @if ($project->configurations->isEmpty())
            <x-ui.card as="div"><x-ui.empty-state title="No unit types yet" icon="building">Sizes and prices show here once they are added.@if ($mayManage)<x-slot:action><x-ui.button :href="route('projects.setup', ['project' => $project, 'step' => 2])">Add unit types</x-ui.button></x-slot:action> @endif</x-ui.empty-state></x-ui.card>
        @else
            <ul class="flex flex-col gap-2 md:hidden">
                @foreach ($project->configurations as $type)
                    <li wire:key="card-{{ $type->id }}" class="num rounded-card border border-line bg-surface p-4 text-[13px] shadow-card">
                        <p class="flex justify-between gap-2 text-[15px] font-semibold"><span>{{ $type->name() }}</span><span>{{ $type->priceLabel() }}</span></p>
                        <p class="mt-1 text-muted">{{ $type->sizeLabel() }} saleable · {{ $type->carpetLabel() }} carpet</p>
                        <p class="text-muted">₹{{ number_format((float) $type->rate_per_saleable_sqft) }} saleable · ₹{{ number_format($type->carpetRate()) }} carpet per sq ft</p>
                        @if ($type->units_count)<p class="mt-1 font-semibold text-success-ink">{{ $type->free_count }} left</p>@endif
                    </li>
                @endforeach
            </ul>
            <x-ui.table label="Unit types" class="hidden md:block" :columns="['Type', 'Saleable', 'Carpet', 'Rate per sq ft', 'Price', 'Units']">
                @foreach ($project->configurations as $type)
                    <tr wire:key="type-{{ $type->id }}" class="num"><td class="font-semibold">{{ $type->name() }}</td><td>{{ $type->sizeLabel() }}</td><td>{{ $type->carpetLabel() }}</td>
                        <td>₹{{ number_format((float) $type->rate_per_saleable_sqft) }} saleable<span class="block text-xs text-muted">₹{{ number_format($type->carpetRate()) }} carpet</span></td>
                        <td class="font-semibold">{{ $type->priceLabel() }}</td><td>{{ $type->units_count ? "{$type->free_count} left of {$type->units_count}" : ($type->planned_units ? "{$type->planned_units} planned" : 'None yet') }}</td></tr>
                @endforeach
            </x-ui.table>
            <p class="text-xs text-muted">Prices are before GST, registration and other charges.</p>
        @endif
        <x-ui.card title="Details">
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                @foreach (['Address' => $project->address, 'RERA number' => $project->rera_number, 'Possession' => $project->possession_on?->format('d/m/Y'), 'Broker commission' => $project->commission_type?->describe((float) $project->commission_value), 'New leads go to' => $project->team->pluck('name')->implode(', ') ?: 'All executives in turn'] as $label => $value)
                    <div><dt class="text-xs text-muted">{{ $label }}</dt><dd class="num break-words font-semibold">{{ $value ?: 'Not set' }}</dd></div>
                @endforeach
            </dl>
            @if ($brochures->isNotEmpty())<div class="mt-4 flex flex-wrap gap-2">@foreach ($brochures as $brochure)<x-ui.button size="sm" variant="secondary" icon="download" target="_blank" rel="noopener" :href="route('projects.media', [$project, $brochure])">{{ $brochure->original_name }}</x-ui.button>@endforeach</div>@endif
        </x-ui.card>
    @elseif ($current === 'units')
        @if (! $total)
            <x-ui.card as="div"><x-ui.empty-state title="No units yet" icon="building">Until units are added, bookings are saved with a unit number typed by hand.@if ($mayManage)<x-slot:action><x-ui.button :href="route('projects.setup', ['project' => $project, 'step' => 3])">Add units</x-ui.button></x-slot:action> @endif</x-ui.empty-state></x-ui.card>
        @else
            <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Unit status">
                <x-ui.filter-chip :active="$status === ''" :count="$total" wire:click="$set('status', '')">All</x-ui.filter-chip>
                @foreach (UnitStatus::cases() as $case)<x-ui.filter-chip :active="$status === $case->value" :count="$counts[$case->value]" wire:click="$set('status', '{{ $case->value }}')"><span aria-hidden="true" class="size-2.5 rounded-full {{ ['available' => 'bg-success', 'blocked' => 'bg-warning', 'booked' => 'bg-brand', 'sold' => 'bg-control'][$case->value] }}"></span>{{ $case->label() }}</x-ui.filter-chip>@endforeach
            </div>
            <div class="flex flex-wrap gap-3">
                @if (count($towers) > 1)<x-ui.select label="Tower" name="tower" class="min-w-36" :options="$towers" :value="$chosen" wire:model.live="tower" />@endif
                @if ($project->configurations->count() > 1)<x-ui.select label="Unit type" name="type" class="min-w-44" placeholder="All types" :options="$project->configurations->mapWithKeys(fn ($type) => [$type->id => $type->name().' · '.$type->sizeLabel()])->all()" wire:model.live="type" />@endif
            </div>
            <x-ui.card as="div" class="overflow-x-auto" tabindex="0" role="region" aria-label="Units by floor">
                @forelse ($floors as $floor => $units)
                    <div wire:key="floor-{{ $chosen }}-{{ $floor }}" class="flex items-start gap-2 py-1">
                        <span class="num sticky left-0 z-10 flex h-control w-9 shrink-0 items-center bg-surface text-xs font-semibold text-muted">{{ $floor === 0 ? 'G' : ($floor < 0 ? 'B'.abs($floor) : 'F'.$floor) }}</span>
                        <div class="flex gap-2">
                            @foreach ($units as $unit)
                                <button type="button" wire:key="unit-{{ $unit->id }}" x-on:click="$dispatch('open-unit', { unit: {{ $unit->id }} })" aria-label="{{ $unit->number }}, {{ $unit->configuration->name() }}, {{ $unit->status->label() }}"
                                    @class(['num flex h-control min-w-16 shrink-0 flex-col items-center justify-center rounded-lg border px-2 text-[13px] font-semibold leading-tight',
                                        'border-success-line bg-success-soft text-success-ink' => $unit->status === UnitStatus::Available, 'border-warning-line bg-warning-soft text-warning-ink' => $unit->status === UnitStatus::Blocked,
                                        'border-brand-line bg-brand-soft text-brand-ink' => $unit->status === UnitStatus::Booked, 'border-line bg-sunken text-muted' => $unit->status === UnitStatus::Sold])>{{ $unit->number }}<span class="text-[10px] font-normal">{{ $unit->configuration->bhk }} BHK</span></button>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <x-ui.empty-state title="No units here" icon="search">Choose another status, tower or type.</x-ui.empty-state>
                @endforelse
            </x-ui.card>
            <p class="text-xs text-muted">Tap a unit to block it for a lead (48 hours) or to record a booking.</p>
        @endif
    @elseif ($current === 'enquiries')
        @php $stages = app(\App\Domain\Support\MasterData::class)->choices('stage'); @endphp
        <div class="grid grid-cols-3 gap-2 sm:grid-cols-5 lg:grid-cols-9" role="group" aria-label="Enquiries by stage">
            @foreach ($stages as $option)
                <button type="button" wire:key="stage-{{ $option->id }}" wire:click="chooseStage({{ $option->id }})" aria-pressed="{{ $stage === (string) $option->id ? 'true' : 'false' }}" class="flex min-h-14 flex-col rounded-control border border-line bg-surface px-3 py-2 text-left hover:border-brand-line aria-pressed:border-brand aria-pressed:bg-brand-soft"><span class="num text-lg font-bold">{{ $stageCounts[$option->id] ?? 0 }}</span><span class="text-xs text-muted">{{ $option->system_meaning === \App\Enums\SystemStage::Won ? 'Booked' : $option->label }}</span></button>
            @endforeach
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @foreach (['open' => 'Open', 'booked' => 'Booked', 'lost' => 'Lost'] as $key => $label)<x-ui.filter-chip :active="$show === $key" wire:click="choose('{{ $key }}')">{{ $label }}</x-ui.filter-chip>@endforeach
            @if ($people)<label class="ml-auto max-sm:w-full"><span class="sr-only">Executive</span><select wire:model.live="person" class="control"><option value="">Every executive</option>@foreach ($people as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>@endif
        </div>
        @if ($leads->isEmpty())
            <x-ui.card as="div"><x-ui.empty-state title="No enquiries here">Leads for this project show here.<x-slot:action><x-ui.button icon="plus" :href="route('leads.create')">Add lead</x-ui.button></x-slot:action></x-ui.empty-state></x-ui.card>
        @else
            <ul class="grid gap-3 lg:grid-cols-2">@foreach ($leads as $lead)<li wire:key="lead-{{ $lead->id }}" class="min-w-0"><x-crm.lead-card :$lead :show-owner="$isManager" /></li>@endforeach</ul>
            @if ($leadTotal > $leads->count())<x-ui.button variant="secondary" class="self-start" :href="route('leads.index', ['project' => $project->id] + ($show === 'open' ? [] : ['show' => 'closed']))">Show all in Leads ({{ $leadTotal }})</x-ui.button>@endif
        @endif
    @else
        <livewire:projects.matches :project-id="$project->id" wire:key="matches-{{ $project->id }}" />
    @endif

    <livewire:projects.unit-sheet />
    <livewire:leads.stage-sheet />
    @if ($mayManage)<livewire:projects.price-sheet />@endif
</div>

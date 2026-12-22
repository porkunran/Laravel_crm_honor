@use(App\Domain\Support\Money)
<div class="flex flex-col gap-5">
    <x-layout.page-header title="Projects" description="What we are selling, and what is left">
        @if ($mayManage)<x-ui.button variant="secondary" icon="download" :href="route('imports', ['kind' => 'projects'])">Import</x-ui.button><x-ui.button icon="plus" :href="route('projects.create')">Add project</x-ui.button>@endif
    </x-layout.page-header>
    @if ($projects->isEmpty())
        <x-ui.card as="div"><x-ui.empty-state title="No projects yet" icon="building">Leads can be saved as "Any / not sure" until the first project is added.</x-ui.empty-state></x-ui.card>
    @else
        <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($projects as $project)
                <li wire:key="project-{{ $project->id }}" class="min-w-0">
                    <a href="{{ $project->is_draft ? route('projects.setup', $project) : route('projects.show', $project) }}" class="flex h-full flex-col overflow-hidden rounded-card border border-line bg-surface shadow-card hover:border-brand-line">
                        <x-crm.project-photo :$project class="h-28 w-full" />
                        <span class="flex flex-1 flex-col gap-1 p-4">
                            <span class="flex items-start justify-between gap-2"><span class="min-w-0 truncate font-semibold">{{ $project->name }}</span><x-crm.project-status :$project /></span>
                            <span class="text-sm text-muted">{{ $project->locality->name ?? 'No location' }}</span>
                            <span class="num text-sm font-semibold">{{ $project->configurations_min_price_min ? Money::short((int) $project->configurations_min_price_min).' – '.Money::short((int) $project->configurations_max_price_max) : 'No prices yet' }}</span>
                            <span class="num mt-auto pt-2 text-xs text-muted">{{ $project->units_count ? "{$project->free_count} of {$project->units_count} available" : 'No units yet' }} · {{ $project->open_leads_count }} open {{ $project->open_leads_count === 1 ? 'lead' : 'leads' }}</span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</div>

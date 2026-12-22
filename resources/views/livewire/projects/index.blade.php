<div class="flex flex-col gap-5">
    <x-layout.page-header title="Projects" description="What new leads can be added to">
        @can('create', \App\Models\Project::class)<x-ui.button icon="plus" wire:click="create">Add project</x-ui.button>@endcan
    </x-layout.page-header>
    @if ($projects->isEmpty())
        <x-ui.card as="div"><x-ui.empty-state title="No projects yet" icon="building">Leads can be saved as "Any / not sure" until the first project is added.</x-ui.empty-state></x-ui.card>
    @else
        <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($projects as $project)
                <li wire:key="project-{{ $project->id }}" class="flex items-start justify-between gap-3 rounded-card border border-line bg-surface p-4 shadow-card">
                    <div class="min-w-0">
                        <h2 class="truncate font-semibold">{{ $project->name }}</h2>
                        <p class="text-sm text-muted">{{ $project->locality->name ?? 'No location' }}</p>
                        <p class="num mt-2 flex flex-wrap items-center gap-2 text-xs text-muted"><x-ui.badge :colour="$project->status->takesEnquiries() ? 'success' : 'neutral'">{{ $project->status->label() }}</x-ui.badge>{{ $project->open_leads_count }} open {{ $project->open_leads_count === 1 ? 'lead' : 'leads' }}</p>
                        @if ($project->team->isNotEmpty())<p class="mt-2 text-xs text-muted">New leads go to {{ $project->team->pluck('name')->implode(', ') }}</p>@endif
                    </div>
                    @can('update', $project)<x-ui.button size="sm" variant="secondary" :aria-label="'Edit '.$project->name" wire:click="edit({{ $project->id }})">Edit</x-ui.button>@endcan
                </li>
            @endforeach
        </ul>
    @endif

    @can('create', \App\Models\Project::class)
    <x-ui.slide-over :title="$editingId ? 'Edit project' : 'Add project'" id="project-form" wire:model="formOpen">
        <x-crm.sheet-form :labels="\App\Livewire\Projects\Index::LABELS" :show="$showErrorSummary" save="Save project">
            <x-ui.input label="Project name" name="name" required wire:model.blur="name" autocomplete="off" placeholder="e.g. Skyline OMR" />
            <x-ui.combobox wire:key="locality-{{ $editingId ?? 'new' }}-{{ (int) $formOpen }}" label="Location" name="locality_id" required :options="$localities" :value="$locality_id" wire:model="locality_id" placeholder="Search locations…" />
            <x-ui.select label="Status" name="status" required :options="$statuses" wire:model="status" hint="New leads can be added while it is Pre-launch or Selling" />
            <fieldset>
                <legend class="text-[13px] font-semibold">Project team <span class="font-normal text-muted">(optional)</span></legend>
                <p class="mb-1 text-xs text-muted">New leads for this project go to these people in turn. With nobody ticked, they go round all executives.</p>
                @foreach ($people as $id => $person)
                    <label wire:key="person-{{ $id }}" class="flex min-h-control cursor-pointer items-center gap-3 text-sm"><input type="checkbox" value="{{ $id }}" wire:model="team_ids" class="size-5 accent-brand">{{ $person }}</label>
                @endforeach
            </fieldset>
        </x-crm.sheet-form>
    </x-ui.slide-over>
    @endcan
</div>

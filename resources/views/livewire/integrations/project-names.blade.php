<x-ui.card title="Other names for our projects">
    <p class="mb-4 text-sm text-muted">When a portal or form calls a project something else, add that name here and its leads land on the right project.</p>
    @if ($aliases->isNotEmpty())
        <ul class="mb-4 divide-y divide-line border-y border-line text-sm" aria-label="Other names">
            @foreach ($aliases as $item)<li wire:key="alias-{{ $item->id }}" class="flex items-center gap-3"><span class="min-w-0 flex-1 truncate">{{ $item->alias }}</span><span class="truncate text-muted">{{ $item->project->name }}</span><x-ui.icon-button icon="x" :label="'Remove '.$item->alias" wire:click="remove({{ $item->id }})" /></li>@endforeach
        </ul>
    @endif
    <form wire:submit="add" novalidate class="flex flex-col gap-3 sm:flex-row sm:items-start">
        <x-ui.input label="Name they use" name="alias" class="sm:min-w-56 sm:flex-1" autocomplete="off" wire:model="alias" />
        <x-ui.select label="Our project" name="project_id" id="f-alias-project" class="sm:min-w-44" placeholder="Choose a project" :options="$projects" wire:model="project_id" />
        <x-ui.button type="submit" size="lg" variant="secondary" loading="add" class="sm:mt-6">Add name</x-ui.button>
    </form>
</x-ui.card>

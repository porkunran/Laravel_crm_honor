<div class="flex flex-col gap-5">
    <x-layout.page-header title="Teams" description="A manager sees the records of everyone in the teams they manage">
        <x-ui.button icon="plus" wire:click="create">Add team</x-ui.button>
    </x-layout.page-header>

    @if ($teams->isEmpty())
        <x-ui.card as="div">
            <x-ui.empty-state title="No teams yet" icon="team">Create a team, choose its manager, then add people to it.
                <x-slot:action><x-ui.button icon="plus" wire:click="create">Add your first team</x-ui.button></x-slot:action>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($teams as $team)
                <li wire:key="team-{{ $team->id }}" class="flex items-start justify-between gap-3 rounded-card border border-line bg-surface p-4 shadow-card">
                    <div class="min-w-0">
                        <h2 class="truncate font-semibold">{{ $team->name }}</h2>
                        <p class="text-sm text-muted">{{ $team->manager ? 'Manager: '.$team->manager->name : 'No manager yet' }}</p>
                        <p class="num mt-1 text-xs text-muted">{{ trans_choice('{0} No active members|{1} 1 active member|[2,*] :count active members', $team->members_count) }}</p>
                    </div>
                    <x-ui.button size="sm" variant="secondary" :aria-label="'Edit '.$team->name" wire:click="edit({{ $team->id }})">Edit</x-ui.button>
                </li>
            @endforeach
        </ul>
    @endif

    <x-ui.slide-over :title="$editingId ? 'Edit team' : 'Add team'" id="team-form" wire:model="formOpen">
        <form wire:submit="save" data-guard novalidate class="flex min-h-0 flex-1 flex-col">
            <div class="flex flex-1 flex-col gap-4 overflow-y-auto p-5 max-sm:min-h-96">
                <x-ui.error-summary :show="$showErrorSummary" :labels="\App\Livewire\Access\Teams::LABELS" />
                <x-ui.input label="Team name" name="name" wire:model.live.blur="name" required autocomplete="off" placeholder="e.g. OMR sales" />
                <x-ui.combobox wire:key="manager-{{ $editingId ?? 'new' }}-{{ (int) $formOpen }}" label="Manager" name="manager_id" :options="$managers" :value="$manager_id" wire:model="manager_id" optional placeholder="Search managers…" hint="Only active managers and admins are listed" />
            </div>
            <div class="flex gap-2.5 border-t border-line p-4">
                <x-ui.button size="lg" variant="secondary" class="flex-1" x-on:click="close()">Cancel</x-ui.button>
                <x-ui.button size="lg" type="submit" class="flex-[2]" loading="save">Save team</x-ui.button>
            </div>
        </form>
    </x-ui.slide-over>
</div>

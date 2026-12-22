<div>
    <x-ui.slide-over :title="\App\Livewire\Leads\ExtrasSheet::TITLES[$mode]" id="extras" wire:model="open">
        @if ($lead)
            <x-crm.sheet-form :labels="\App\Livewire\Leads\ExtrasSheet::LABELS" :show="$showErrorSummary" :save="$mode === 'project' ? 'Create second lead' : 'Save'">
                @if ($mode === 'note')
                    <x-ui.textarea label="Note" name="note" required rows="5" :max="2000" wire:model="note" />
                @elseif ($mode === 'project')
                    <p class="text-sm text-muted">Creates a second, linked lead for {{ $lead->customer->name }} with the same requirement and its own follow-ups.</p>
                    <x-ui.select label="Project" name="project_id" required placeholder="Choose a project" :options="$projects" wire:model="project_id" />
                @else
                    <p class="text-sm text-muted">Now with {{ $lead->owner->name ?? 'nobody' }}. The next follow-up moves to the new owner.</p>
                    <x-ui.select label="New owner" name="owner_id" required placeholder="Choose a person" :options="$people" wire:model="owner_id" />
                @endif
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>

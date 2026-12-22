<div>
    <x-ui.slide-over :title="\App\Livewire\Leads\ExtrasSheet::TITLES[$mode]" id="extras" wire:model="open">
        @if ($lead)
            <x-crm.sheet-form :labels="\App\Livewire\Leads\ExtrasSheet::LABELS" :show="$showErrorSummary" :save="$mode === 'project' ? 'Create second lead' : 'Save'">
                @if ($mode === 'note')
                    <x-ui.textarea label="Note" name="note" required rows="5" :max="2000" wire:model="note" />
                @elseif ($mode === 'first_project')
                    <p class="text-sm text-muted">This lead came in without a project we recognise. Its message says what they asked about.</p>
                    <x-ui.select label="Project" name="project_id" required placeholder="Choose a project" :options="$projects" wire:model="project_id" />
                @elseif ($mode === 'project')
                    <p class="text-sm text-muted">Creates a second, linked lead for {{ $lead->customer->name }} with the same requirement and its own follow-ups.</p>
                    <x-ui.select label="Project" name="project_id" required placeholder="Choose a project" :options="$projects" wire:model="project_id" />
                @elseif ($mode === 'broker')
                    <x-ui.combobox label="Broker" name="partner_id" required :options="$brokers" :value="$partner_id" wire:model="partner_id" placeholder="Search brokers…" />
                    <p class="text-xs text-muted">{{ $lead->missingBroker() ? 'The broker has credit for this customer until the lead closes.' : 'We already have this lead, so a manager decides whether the broker gets the credit.' }}</p>
                @else
                    <p class="text-sm text-muted">Now with {{ $lead->owner->name ?? 'nobody' }}. The next follow-up moves to the new owner.</p>
                    <x-ui.select label="New owner" name="owner_id" required placeholder="Choose a person" :options="$people" wire:model="owner_id" />
                @endif
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>

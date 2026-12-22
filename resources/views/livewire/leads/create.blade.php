<div class="flex w-full max-w-2xl flex-col gap-5">
    <x-layout.page-header title="New lead" description="6 required fields. More details can be added after saving." />
    <x-ui.card as="div">
        <form wire:submit="save" data-guard novalidate class="flex flex-col gap-5">
            <x-ui.error-summary :show="$showErrorSummary" :labels="\App\Livewire\Leads\Create::LABELS" />

            <x-ui.input label="Mobile number" name="mobile" type="tel" inputmode="tel" prefix="+91" required autocomplete="off" wire:model.live.debounce.400ms="mobile" placeholder="98400 12345" />

            @if ($known)
                <x-ui.banner type="warning" icon="triangle">
                    <b>Existing customer: {{ $known->name }}</b><br>
                    @if ($canOpenKnown)
                        @if ($lastLead){{ $lastLead->code }} · {{ $lastLead->projectName() }} · {{ $lastLead->stage->label }}@if ($lastLead->closeReason()): {{ $lastLead->closeReason() }}@endif. @endif
                        <a href="{{ route('customers.show', $known) }}" class="font-semibold underline underline-offset-2">Open history</a>
                    @else
                        Looked after by {{ $known->owner->name ?? 'nobody yet' }}.
                    @endif
                    {{ $openLead ? "They already have an open lead for this project ({$openLead->code}). Saving adds this enquiry to it." : 'Saving adds this as a new enquiry.' }}
                </x-ui.banner>
            @endif

            <x-ui.input label="Name" name="name" required autocomplete="off" wire:model.blur="name" />

            <div class="grid grid-cols-2 gap-3">
                <x-ui.select label="Source" name="source_id" required placeholder="Choose" :options="$sources" wire:model.live="source_id" />
                <x-ui.select label="Project" name="project_id" required placeholder="Choose" :options="$projects" wire:model.live="project_id" />
            </div>

            <x-ui.chips label="Bedrooms" name="bhk" optional :options="[1 => '1 BHK', 2 => '2 BHK', 3 => '3 BHK', 4 => '4+']" :columns="4" wire:model="bhk" />
            <x-crm.budget-fields :hint="$budgetText" />
            <x-crm.locality-picker :names="$localityNames" :chosen="$locality_ids" />
            <x-crm.next-step label="First follow-up" :options="$nextOptions" :choice="$next_choice" :date="$next_date" />
            <x-ui.input label="Email" name="email" type="email" optional autocomplete="off" wire:model.blur="email" />
            <x-ui.textarea label="Note" name="message" optional rows="2" wire:model="message" placeholder="What did they ask for?" />

            <p class="text-xs text-muted">{{ $assignment->user ? "Goes to {$assignment->user->name} ({$assignment->rule->label()})" : 'Nobody is available to take new leads. A manager will be told to choose an owner.' }}</p>

            <div class="flex gap-2.5">
                <x-ui.button size="lg" variant="secondary" class="flex-1" :href="route('leads.index')">Cancel</x-ui.button>
                <x-ui.button size="lg" type="submit" class="flex-[2]" loading="save">Save lead</x-ui.button>
            </div>
        </form>
    </x-ui.card>
</div>

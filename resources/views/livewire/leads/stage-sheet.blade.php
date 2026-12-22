@use(App\Enums\SystemStage)
<div>
    <x-ui.slide-over :title="$lead ? $lead->customer->name.': stage' : 'Stage'" id="stage" wire:model="open">
        @if ($lead)
            <x-crm.sheet-form :labels="\App\Livewire\Leads\StageSheet::LABELS" :show="$showErrorSummary" :save="match ($meaning) { SystemStage::Won => 'Save booking', SystemStage::Lost => 'Close as Lost', SystemStage::Disqualified => 'Disqualify', default => 'Save' }">
                <x-ui.chips label="Stage" name="stage" :options="$stages" wire:model.live="stage" />
                @if ($meaning === SystemStage::Won)
                    @unless ($lead->project_id)<x-ui.select label="Project booked" name="booked_project_id" required placeholder="Choose a project" :options="$projects" wire:model="booked_project_id" />@endunless
                    <div class="grid grid-cols-2 gap-3">
                        <x-ui.input label="Unit" name="unit_label" required wire:model="unit_label" placeholder="e.g. B504" autocomplete="off" />
                        <x-ui.date-picker label="Booking date" name="booked_on" required :value="$booked_on" :max="today()->toDateString()" wire:model="booked_on" />
                        <x-ui.input label="Agreement value" name="agreement_value" prefix="₹" required wire:model="agreement_value" placeholder="46.2 L" autocomplete="off" />
                        <x-ui.input label="Booking amount" name="booking_amount" prefix="₹" required wire:model="booking_amount" placeholder="2 L" autocomplete="off" />
                    </div>
                    @if ($others)<x-ui.toggle label="Close their other open leads too" name="close_others" :hint="$others.' · as Bought in our other project'" wire:model="close_others" />@endif
                @elseif ($meaning && ! $meaning->isOpen())
                    <x-ui.select label="Reason" name="reason_id" required placeholder="Choose a reason" :options="$reasons" wire:model="reason_id" />
                    <x-ui.textarea label="Note" name="note" optional rows="2" wire:model="note" />
                    <p class="text-xs text-muted">{{ $meaning === SystemStage::Lost ? 'The customer and what they need are kept, so a project that fits can bring them back.' : 'Use this for spam, duplicates and wrong contacts. It is left out of conversion figures.' }}</p>
                @else
                    @if ($needsVisit)<x-crm.date-time label="Visit date" :date="$next_date" />@endif
                    <x-ui.textarea label="Note" name="note" optional rows="2" wire:model="note" />
                @endif
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>

<div>
    <x-ui.slide-over title="What they need" id="requirement" wire:model="open">
        @if ($lead)
            <x-crm.sheet-form :labels="\App\Livewire\Leads\RequirementSheet::LABELS" :show="$showErrorSummary">
                <x-ui.chips label="Bedrooms" name="bhk" :options="[1 => '1 BHK', 2 => '2 BHK', 3 => '3 BHK', 4 => '4+']" :columns="4" wire:model="bhk" />
                <x-crm.budget-fields hint="&quot;45&quot; means 45 lakh; use Cr for crore." />
                <x-crm.locality-picker :names="$localityNames" :chosen="$locality_ids" />
                <div class="grid grid-cols-2 gap-3">
                    <x-ui.input label="Area from" name="area_min_sqft" suffix="sq ft" inputmode="numeric" wire:model.live.blur="area_min_sqft" autocomplete="off" />
                    <x-ui.input label="Area to" name="area_max_sqft" suffix="sq ft" inputmode="numeric" wire:model.live.blur="area_max_sqft" autocomplete="off" />
                </div>
                <p class="-mt-2 text-xs text-muted">Saleable area</p>
                <x-ui.input label="Highest rate per sq ft" name="rate_max" prefix="₹" optional inputmode="decimal" wire:model.live.blur="rate_max" hint="On saleable area, before GST and registration" autocomplete="off" />
                <div class="grid grid-cols-2 gap-3">
                    <x-ui.select label="Purpose" name="purpose_id" placeholder="Not known" :options="$purposes" wire:model="purpose_id" />
                    <x-ui.select label="Timeline" name="timeline_id" placeholder="Not known" :options="$timelines" wire:model="timeline_id" />
                </div>
                <x-ui.textarea label="Notes" name="notes" optional rows="3" :max="2000" wire:model="notes" />
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>

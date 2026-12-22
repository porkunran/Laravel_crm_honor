<div>
    <x-ui.slide-over title="Contact details" id="customer-edit" wire:model="open">
        <x-crm.sheet-form :labels="\App\Livewire\Customers\EditSheet::LABELS" :show="$showErrorSummary">
            <x-ui.input label="Name" name="name" required wire:model.live.blur="name" autocomplete="off" />
            <x-ui.input label="Mobile number" name="mobile" type="tel" required wire:model.live.blur="mobile" autocomplete="off" />
            <x-ui.input label="Email" name="email" type="email" optional wire:model.live.blur="email" autocomplete="off" />
        </x-crm.sheet-form>
    </x-ui.slide-over>
</div>

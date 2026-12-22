@props(['hint' => null])
<fieldset class="flex flex-col gap-1.5">
    <legend class="mb-1.5 text-[13px] font-semibold">Budget * <span class="font-normal text-muted">(minimum or maximum)</span></legend>
    <div class="grid grid-cols-2 gap-3">
        <x-ui.input label="Minimum" name="budget_min" prefix="₹" wire:model.live.blur="budget_min" autocomplete="off" placeholder="40 L" />
        <x-ui.input label="Maximum" name="budget_max" prefix="₹" wire:model.live.blur="budget_max" autocomplete="off" placeholder="45 L" />
    </div>
    @if ($hint)<p class="num text-xs text-muted" aria-live="polite">{{ $hint }}</p>@endif
</fieldset>

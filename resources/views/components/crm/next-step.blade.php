{{-- "When next?" for components that use the WithNextStep trait. --}}
@props(['label' => 'Next follow-up', 'options', 'choice', 'date' => null, 'kind' => false])
<div class="flex flex-col gap-3">
    <x-ui.chips :$label name="next_choice" :$options required :columns="3" wire:model.live="next_choice" />
    @if ($choice === 'pick')<x-crm.date-time :$date />@endif
    @if ($kind && $choice !== 'keep')
        <div class="grid grid-cols-2 gap-3">
            <x-ui.select label="Type" name="next_type" :options="\App\Enums\FollowUpType::choices()" wire:model="next_type" />
            <x-ui.input label="What for" name="next_title" optional wire:model="next_title" maxlength="150" placeholder="e.g. Price sheet" autocomplete="off" />
        </div>
    @endif
</div>

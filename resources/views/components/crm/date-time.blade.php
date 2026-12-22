@props(['date' => null, 'label' => 'Date'])
<div class="grid grid-cols-[3fr_2fr] gap-3">
    <x-ui.date-picker :$label name="next_date" :value="$date" :min="today()->toDateString()" required wire:model="next_date" />
    <x-ui.input label="Time" name="next_time" type="time" required wire:model="next_time" />
</div>

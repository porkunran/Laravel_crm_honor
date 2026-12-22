{{-- Filters for custom fields. The screen keeps them in $custom, by the field's form name. --}}
@props(['fields', 'custom' => []])
@use(App\Enums\CustomFieldType)
@foreach ($fields as $field)
    @php $name = 'custom.'.$field->field(); @endphp
    <div wire:key="custom-filter-{{ $field->id }}">
        @if ($field->type === CustomFieldType::Choice)
            <x-ui.select :label="$field->label" :$name placeholder="Any" :options="$field->options->pluck('label', 'id')->all()" wire:model.live="{{ $name }}" />
        @elseif ($field->type->isRange())
            <fieldset class="flex flex-col gap-1.5"><legend class="mb-1.5 text-[13px] font-semibold">{{ $field->label }}</legend>
                <div class="grid grid-cols-2 gap-3">
                    @foreach (['from' => 'From', 'to' => 'To'] as $end => $text)
                        @if ($field->type === CustomFieldType::Date)<x-ui.date-picker :label="$text" :name="$name.'_'.$end" :value="($custom[$field->field().'_'.$end] ?? null) ?: null" wire:model.live="{{ $name }}_{{ $end }}" />
                        @else<x-ui.input :label="$text" :name="$name.'_'.$end" inputmode="decimal" autocomplete="off" wire:model.live.blur="{{ $name }}_{{ $end }}" />@endif
                    @endforeach
                </div></fieldset>
        @else
            <x-ui.input :label="$field->label" :$name autocomplete="off" placeholder="Contains…" wire:model.live.debounce.400ms="{{ $name }}" />
        @endif
    </div>
@endforeach

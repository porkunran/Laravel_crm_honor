@use(App\Enums\CustomFieldType)
<div>
    <x-ui.slide-over title="More details" id="custom-fields" wire:model="open">
        <x-crm.sheet-form :labels="$fields->mapWithKeys(fn ($field) => ['values.'.$field->field() => $field->label])->all()" :show="$showErrorSummary">
            @foreach ($fields as $field)
                @php $name = 'values.'.$field->field(); @endphp
                <div wire:key="field-{{ $field->id }}">
                    @if ($field->type === CustomFieldType::Choice)
                        <x-ui.select :label="$field->label" :$name optional placeholder="Not given" :options="$field->choices((int) ($values[$field->field()] ?? 0))" wire:model.live="{{ $name }}" />
                    @elseif ($field->type === CustomFieldType::Date)
                        <x-ui.date-picker :label="$field->label" :$name optional :value="($values[$field->field()] ?? null) ?: null" wire:model.live="{{ $name }}" />
                    @else
                        <x-ui.input :label="$field->label" :$name optional autocomplete="off" :inputmode="$field->type === CustomFieldType::Number ? 'decimal' : 'text'" wire:model.live.blur="{{ $name }}" />
                    @endif
                </div>
            @endforeach
        </x-crm.sheet-form>
    </x-ui.slide-over>
</div>

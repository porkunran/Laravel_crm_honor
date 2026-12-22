@use(App\Enums\CustomFieldEntity)
@use(App\Enums\CustomFieldType)
<div class="flex max-w-3xl flex-col gap-5">
    <x-layout.page-header title="Custom fields" description="Extra details to ask for. They are optional, and lists can be filtered by them." />

    @foreach (CustomFieldEntity::cases() as $for)
        @php $fields = $groups->get($for->value, collect()); @endphp
        <section aria-labelledby="fields-{{ $for->value }}" class="flex flex-col gap-3">
            <div class="flex items-center justify-between gap-3">
                <h2 id="fields-{{ $for->value }}" class="text-base font-semibold">{{ $for->label() }}</h2>
                <x-ui.button size="sm" variant="secondary" icon="plus" wire:click="create('{{ $for->value }}')">Add field<span class="sr-only"> for {{ $for->label() }}</span></x-ui.button>
            </div>
            @if ($fields->isEmpty())
                <x-ui.card as="div"><p class="text-sm text-muted">{{ $for === CustomFieldEntity::Lead ? 'No fields yet. For example: "Bank for the loan" or "Next visit with family".' : 'No fields yet. For example: "Birthday" or "Company".' }}</p></x-ui.card>
            @else
                <ul class="divide-y divide-line rounded-card border border-line bg-surface shadow-card">
                    @foreach ($fields as $field)
                        <li wire:key="field-{{ $field->id }}" class="flex flex-wrap items-center gap-x-2 gap-y-1 px-3 py-2 sm:px-4">
                            <div class="min-w-0 flex-1">
                                <p class="flex flex-wrap items-center gap-2"><span class="break-words text-sm font-semibold">{{ $field->label }}</span>@unless ($field->is_active)<x-ui.badge>Hidden</x-ui.badge>@endunless</p>
                                <p class="text-xs text-muted">{{ $field->type === CustomFieldType::Choice ? $field->options->where('is_active', true)->pluck('label')->implode(', ') : $field->type->label() }}</p>
                            </div>
                            <div class="flex items-center">
                                <x-ui.icon-button icon="arrow-up" :label="'Move '.$field->label.' up'" wire:click="move({{ $field->id }}, -1)" :disabled="$loop->first" />
                                <x-ui.icon-button icon="arrow-down" :label="'Move '.$field->label.' down'" wire:click="move({{ $field->id }}, 1)" :disabled="$loop->last" />
                                <x-ui.icon-button icon="edit" :label="'Edit '.$field->label" wire:click="edit({{ $field->id }})" />
                                @if ($field->is_active)
                                    <x-ui.icon-button icon="x" :label="'Hide '.$field->label" wire:click="setActive({{ $field->id }}, false)" />
                                @else
                                    <x-ui.icon-button icon="check" :label="'Show '.$field->label.' again'" wire:click="setActive({{ $field->id }}, true)" />
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endforeach

    <x-ui.slide-over :title="$editing ? 'Edit field' : 'Add field'" id="field-form" wire:model="formOpen">
        <x-crm.sheet-form :labels="\App\Livewire\Settings\CustomFields::LABELS" :show="$showErrorSummary">
            <x-ui.input label="Name" name="label" required autocomplete="off" wire:model.live.blur="label" />
            @if ($editing)
                <p class="text-sm text-muted">Kind of answer: <b class="text-ink">{{ $editing->type->label() }}</b>. It can't change, because answers are already kept that way.</p>
            @else
                <x-ui.select label="Kind of answer" name="type" required :options="CustomFieldType::choices()" wire:model.live="type" />
            @endif
            @if ($type === CustomFieldType::Choice->value)
                <fieldset class="flex flex-col gap-2" id="f-options">
                    <legend class="mb-1.5 text-[13px] font-semibold">Choices<span aria-hidden="true"> *</span><span class="sr-only"> (required)</span></legend>
                    @foreach ($options as $index => $option)
                        <div wire:key="choice-{{ $index }}" class="flex items-start gap-1">
                            <label class="flex-1"><span class="sr-only">Choice {{ $index + 1 }}</span><input type="text" autocomplete="off" maxlength="100" wire:model="options.{{ $index }}.label" class="control"></label>
                            <x-ui.icon-button icon="x" :label="'Remove choice '.($index + 1)" wire:click="removeOption({{ $index }})" />
                        </div>
                    @endforeach
                    @error('options')<p class="flex items-start gap-1.5 text-xs text-danger-ink"><x-ui.icon name="alert" class="size-4" /> {{ $message }}</p>@enderror
                    <x-ui.button size="sm" variant="ghost" icon="plus" class="self-start" wire:click="addOption">Add choice</x-ui.button>
                    @if ($editing)<p class="text-xs text-muted">Records that already have a removed choice keep it.</p>@endif
                </fieldset>
            @endif
        </x-crm.sheet-form>
    </x-ui.slide-over>
</div>

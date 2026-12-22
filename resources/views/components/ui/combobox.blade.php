{{-- Searchable select. $options is [value => label]. Bind with wire:model like any input. --}}
@props(['label', 'name', 'options' => [], 'id' => null, 'value' => null, 'placeholder' => 'Search…', 'hint' => null, 'required' => false, 'optional' => false, 'error' => null])
@php
    $id ??= 'f-'.str_replace(['.', '_'], '-', $name);
    $invalid = $error || $errors->has($name);
    $describedBy = $invalid ? "{$id}-error" : ($hint ? "{$id}-hint" : null);
    $items = collect($options)->map(fn ($text, $key) => ['value' => $key, 'label' => $text])->values();
@endphp
<x-ui.field :$label :$id :$name :$hint :$required :$optional :$error {{ $attributes->only('class') }}>
    <div x-data="combobox({ options: @js($items), value: @js($value) })" x-modelable="value" {{ $attributes->except('class') }}
        x-on:click.outside="hide()" x-on:focusout="if (! $el.contains($event.relatedTarget)) hide()" class="relative">
        <input id="{{ $id }}" x-ref="input" type="text" role="combobox" autocomplete="off" placeholder="{{ $placeholder }}"
            aria-autocomplete="list" aria-controls="{{ $id }}-list" x-bind:aria-expanded="open" x-bind:aria-activedescendant="open && filtered.length ? '{{ $id }}-option-' + active : null"
            aria-invalid="{{ $invalid ? 'true' : 'false' }}" @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            x-bind:value="open ? search : (selected?.label ?? '')"
            x-on:focus="show()" x-on:click="show()" x-on:input.stop="show(); search = $el.value; active = 0" x-on:change.stop
            x-on:keydown.down.prevent="move(1)" x-on:keydown.up.prevent="move(-1)"
            x-on:keydown.enter="if (open) { $event.preventDefault(); choose(filtered[active]) }" x-on:keydown.escape="if (open) { $event.stopPropagation(); hide() }"
            class="control pr-20">
        <div class="absolute inset-y-0 right-1 flex items-center">
            <button type="button" x-show="selected" x-cloak x-on:click="clear()" aria-label="Clear {{ $label }}" class="flex size-9 items-center justify-center text-muted hover:text-ink"><x-ui.icon name="x" class="size-4" /></button>
            <x-ui.icon name="chevron-down" class="pointer-events-none mr-2 size-4 text-muted" />
        </div>
        <ul id="{{ $id }}-list" x-ref="list" x-show="open" x-cloak role="listbox" aria-labelledby="{{ $id }}-label"
            class="absolute z-30 mt-1 max-h-64 w-full overflow-y-auto rounded-control border border-line bg-surface p-1 shadow-pop">
            <template x-for="(option, index) in filtered" x-bind:key="option.value">
                <li role="option" x-bind:id="'{{ $id }}-option-' + index" x-bind:aria-selected="String(option.value) === String(value)" x-bind:data-active="index === active"
                    x-on:mousedown.prevent="choose(option)" x-on:mouseenter="active = index"
                    class="flex min-h-control cursor-pointer items-center justify-between gap-2 rounded-lg px-3 text-sm data-[active=true]:bg-brand-soft data-[active=true]:text-brand-ink">
                    <span x-text="option.label"></span>
                    <x-ui.icon name="check" class="size-4" x-show="String(option.value) === String(value)" />
                </li>
            </template>
            <li x-show="filtered.length === 0" class="px-3 py-3 text-sm text-muted">Nothing found. Try another spelling.</li>
        </ul>
    </div>
</x-ui.field>

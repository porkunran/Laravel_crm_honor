{{-- Shows and accepts dd/mm/yyyy; the bound value is yyyy-mm-dd. --}}
@props(['label', 'name', 'id' => null, 'value' => null, 'min' => null, 'max' => null, 'hint' => null, 'required' => false, 'optional' => false, 'error' => null])
@php
    $id ??= 'f-'.str_replace(['.', '_'], '-', $name);
    $invalid = $error || $errors->has($name);
    $describedBy = $invalid ? "{$id}-error" : ($hint ? "{$id}-hint" : null);
@endphp
<x-ui.field :$label :$id :$name :$hint :$required :$optional :$error {{ $attributes->only('class') }}>
    <div x-data="datePicker({ value: @js($value), min: @js($min), max: @js($max) })" x-modelable="value" {{ $attributes->except('class') }}
        x-on:click.outside="open = false" x-on:keydown.escape="if (open) { $event.stopPropagation(); close() }" class="relative">
        <input id="{{ $id }}" x-ref="input" type="text" inputmode="numeric" autocomplete="off" placeholder="dd/mm/yyyy" x-model="text" x-on:input.stop x-on:change.stop="commitText()"
            x-bind:aria-invalid="invalid || {{ $invalid ? 'true' : 'false' }}" @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif class="control num pr-12">
        <button type="button" x-on:click="toggle()" x-bind:aria-expanded="open" aria-label="Open calendar for {{ $label }}" class="absolute inset-y-0 right-0 flex w-12 items-center justify-center text-muted hover:text-ink"><x-ui.icon name="calendar" /></button>
        <p x-show="invalid" x-cloak role="alert" class="mt-1.5 text-xs text-danger-ink">Enter a real date as dd/mm/yyyy{{ $min || $max ? ' within the allowed range' : '' }}</p>

        <div x-show="open" x-cloak x-transition.opacity role="dialog" aria-label="Choose a date" class="absolute z-30 mt-1 w-[19.5rem] max-w-[calc(100vw-2rem)] rounded-card border border-line bg-surface p-2 shadow-pop">
            <div class="flex items-center justify-between">
                <x-ui.icon-button icon="chevron-left" label="Previous month" x-on:click="shiftMonth(-1)" />
                <span class="text-sm font-semibold" x-text="title" aria-live="polite"></span>
                <x-ui.icon-button icon="chevron-right" label="Next month" x-on:click="shiftMonth(1)" />
            </div>
            <div class="grid grid-cols-7 text-center text-[11px] font-semibold text-muted" aria-hidden="true">
                @foreach (['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'] as $day)<span class="py-1">{{ $day }}</span>@endforeach
            </div>
            <div x-ref="grid" class="grid grid-cols-7" x-on:keydown.left.prevent="moveFocus(-1)" x-on:keydown.right.prevent="moveFocus(1)" x-on:keydown.up.prevent="moveFocus(-7)" x-on:keydown.down.prevent="moveFocus(7)">
                <template x-for="day in days" x-bind:key="day.iso">
                    <button type="button" x-on:click="pick(day)" x-text="day.day" x-bind:data-date="day.iso" x-bind:aria-label="day.label" x-bind:aria-pressed="day.iso === value" x-bind:disabled="day.disabled"
                        x-bind:tabindex="day.iso === (focused ?? value) ? 0 : -1"
                        class="num flex h-10 items-center justify-center rounded-lg text-sm hover:bg-brand-soft disabled:cursor-not-allowed disabled:line-through disabled:opacity-40 aria-pressed:bg-brand aria-pressed:font-semibold aria-pressed:text-on-brand"
                        x-bind:class="{ 'text-muted': day.outside && day.iso !== value, 'font-bold underline underline-offset-4': day.today }"></button>
                </template>
            </div>
        </div>
    </div>
</x-ui.field>

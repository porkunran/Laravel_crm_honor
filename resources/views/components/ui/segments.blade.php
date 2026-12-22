{{-- A two- or three-way switch. $options is [value => label]. --}}
@props(['label', 'name', 'options'])
<fieldset {{ $attributes->only('class')->class('grid auto-cols-fr grid-flow-col rounded-control bg-sunken p-1 text-[13px] font-semibold') }}>
    <legend class="sr-only">{{ $label }}</legend>
    @foreach ($options as $value => $text)
        <label class="cursor-pointer">
            <input type="radio" name="{{ $name }}" value="{{ $value }}" {{ $attributes->except('class') }} class="peer sr-only">
            <span class="flex min-h-9 items-center justify-center whitespace-nowrap rounded-lg px-3 text-muted peer-checked:bg-surface peer-checked:text-ink peer-checked:shadow-card peer-focus-visible:outline-2 peer-focus-visible:outline-brand">{{ $text }}</span>
        </label>
    @endforeach
</fieldset>

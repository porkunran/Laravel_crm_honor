{{-- Submit button for plain HTML forms: locks and shows progress after the first press. --}}
@props(['busy' => 'Please wait…'])
<button type="submit" x-data="{ busy: false }" x-init="$el.form.addEventListener('submit', () => busy = true); window.addEventListener('pageshow', () => busy = false)" x-bind:disabled="busy || $store.connection.offline"
    {{ $attributes->class('inline-flex min-h-control-lg items-center justify-center gap-2 rounded-control bg-brand px-5 text-[15px] font-semibold text-on-brand hover:bg-brand-hover disabled:cursor-not-allowed disabled:opacity-60') }}>
    <span x-show="! busy">{{ $slot }}</span>
    <span x-show="busy" x-cloak class="inline-flex items-center gap-2"><x-ui.spinner /> {{ $busy }}</span>
</button>

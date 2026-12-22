{{-- Stays above open forms, because that is where people are when the connection or session drops. --}}
<div x-data="connectionBanners" class="sticky top-0 z-[55] flex flex-col sm:max-w-2xl">
    <x-ui.banner type="offline" x-show="offline" x-cloak class="m-3 mb-0">You're offline. Changes can't be saved until you reconnect.</x-ui.banner>
    <x-ui.banner type="warning" x-show="signedOut" x-cloak class="m-3 mb-0">
        Your session ended. Sign in again in a new tab, then come back; what you typed here is kept.
        <x-slot:action><x-ui.button size="sm" :href="route('login')" target="_blank">Sign in</x-ui.button></x-slot:action>
    </x-ui.banner>
</div>

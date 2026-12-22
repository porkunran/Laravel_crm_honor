{{-- Bottom of the screen on phones, top right on desktop. Raise one with $this->dispatch('snackbar', …). --}}
<div x-data="snackbars(@js(session('snackbar')))" x-on:snackbar.window="push($event.detail)" aria-live="polite"
    class="pointer-events-none fixed inset-x-4 bottom-24 z-[60] flex flex-col gap-2 sm:inset-x-auto sm:bottom-auto sm:right-5 sm:top-5 sm:w-96">
    <template x-for="item in items" x-bind:key="item.id">
        <div x-transition x-bind:role="item.type === 'success' ? 'status' : 'alert'" class="pointer-events-auto flex flex-col gap-1.5 rounded-control px-3.5 py-3 text-[13px] text-white shadow-pop"
            x-bind:class="{ success: 'bg-[#111827] dark:bg-[#2c3445]', warning: 'bg-[#78350f]', error: 'bg-[#7f1d1d]' }[item.type]">
            <div class="flex items-center gap-2.5">
                <span x-show="item.type === 'success'" class="flex size-5 items-center justify-center rounded-full bg-[#15803d]"><x-ui.icon name="check" class="size-3" /></span>
                <span class="flex-1" x-text="item.message"></span>
                <button type="button" x-show="item.retry !== null" x-on:click="runRetry(item)" class="min-h-9 px-1 font-bold underline underline-offset-2">Retry</button>
                <button type="button" x-on:click="close(item.id)" aria-label="Close message" class="-mr-2 flex size-9 items-center justify-center"><x-ui.icon name="x" class="size-4" /></button>
            </div>
            <span x-show="item.reference" class="num text-[11px] opacity-90">Reference: <span x-text="item.reference"></span> · share this with support</span>
        </div>
    </template>
</div>

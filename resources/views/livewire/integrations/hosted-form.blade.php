<x-ui.card title="Ready-made form for your website">
    <x-slot:actions><x-ui.button size="sm" variant="secondary" :href="$address" target="_blank" rel="noopener">See the form</x-ui.button></x-slot:actions>
    <p class="mb-4 text-sm text-muted">Paste one line where the form should appear. In WordPress and most website builders, use a "Custom HTML" block. Change the choices below for a page that needs its own form.</p>
    <div class="flex flex-col gap-4">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.input label="Name of the form" name="form" id="f-hosted-form" optional autocomplete="off" maxlength="100" placeholder="Such as Home page" hint="Shown with each lead" wire:model.live.debounce.400ms="form" />
            <x-ui.select label="Project already chosen" name="project" id="f-hosted-project" optional placeholder="None: the visitor chooses" :options="$projects" wire:model.live="project" />
        </div>
        <x-ui.copy wire:key="script-{{ md5($script) }}" label="Script line" :value="$script" hint="Recommended: the form takes the height it needs" />
        <x-ui.copy wire:key="iframe-{{ md5($iframe) }}" label="Iframe line" :value="$iframe" hint="For website builders that don't allow scripts" />
        @unless ($hasTurnstile)<x-ui.banner type="info">Spam is caught by a hidden field, a timer and a limit for each visitor. If spam still gets in, add free Cloudflare Turnstile keys under Website forms › Change.</x-ui.banner>@endunless
    </div>
</x-ui.card>

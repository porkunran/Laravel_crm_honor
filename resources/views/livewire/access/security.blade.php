<div class="flex max-w-2xl flex-col gap-5">
    <x-layout.page-header title="Security and theme" />

    @if ($required && ! $on)
        <x-ui.banner type="warning" icon="shield">Your role needs two-step sign-in. Set it up below to open the rest of the CRM.</x-ui.banner>
    @endif

    <x-ui.card title="Two-step sign-in">
        <x-slot:actions><x-ui.badge :colour="$on ? 'success' : 'warning'">{{ $on ? 'On' : 'Off' }}</x-ui.badge></x-slot:actions>

        @if ($recoveryCodes)
            <div class="mb-5 flex flex-col gap-3" x-data="{ copied: false }">
                <x-ui.banner type="warning" icon="key">Save these recovery codes now. They are shown only once. Each one signs you in once if you lose your phone.</x-ui.banner>
                <pre x-ref="codes" class="num rounded-control bg-sunken p-4 text-sm leading-7">{{ implode("\n", $recoveryCodes) }}</pre>
                <x-ui.button size="sm" variant="secondary" class="self-start" x-on:click="navigator.clipboard.writeText($refs.codes.textContent).then(() => copied = true)"><span x-text="copied ? 'Copied' : 'Copy codes'">Copy codes</span></x-ui.button>
            </div>
        @endif

        @if ($settingUp)
            <ol class="flex list-decimal flex-col gap-4 pl-5 text-sm">
                <li>Install an authenticator app on your phone, such as Google Authenticator or Microsoft Authenticator.</li>
                <li>Scan this code with the app, or type the key by hand.
                    <div class="mt-3 flex flex-wrap items-center gap-4">
                        <div class="rounded-control bg-white p-3" role="img" aria-label="QR code for your authenticator app">{!! $qrCode !!}</div>
                        <div><p class="text-xs text-muted">Key</p><p class="num select-all break-all font-semibold">{{ chunk_split($secretKey, 4, ' ') }}</p></div>
                    </div>
                </li>
                <li>Enter the 6-digit code the app shows.
                    <form wire:submit="confirmTwoFactor" novalidate class="mt-3 flex max-w-xs flex-col gap-3">
                        <x-ui.input label="Code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" wire:model="code" required />
                        <x-ui.button type="submit" loading="confirmTwoFactor" loading-text="Checking…">Turn on</x-ui.button>
                    </form>
                </li>
            </ol>
        @else
            <p class="mb-4 text-sm text-muted">{{ $on ? 'Each sign-in asks for a code from your authenticator app.' : 'Add a code from your phone to each sign-in, so a stolen password is not enough.' }}</p>
            <form wire:submit="{{ $on ? 'newRecoveryCodes' : 'startTwoFactor' }}" novalidate class="flex max-w-xs flex-col gap-3">
                <x-ui.input label="Your password" name="two_factor_password" type="password" autocomplete="current-password" wire:model="two_factor_password" required />
                <div class="flex flex-wrap gap-2.5">
                    @if ($on)
                        <x-ui.button type="submit" variant="secondary" loading="newRecoveryCodes" loading-text="Please wait…">Make new recovery codes</x-ui.button>
                        @unless ($required)<x-ui.button variant="danger" wire:click="turnOffTwoFactor" loading="turnOffTwoFactor" loading-text="Please wait…">Turn off</x-ui.button>@endunless
                    @else
                        <x-ui.button type="submit" loading="startTwoFactor" loading-text="Please wait…">Set up</x-ui.button>
                    @endif
                </div>
            </form>
        @endif
    </x-ui.card>

    <x-ui.card title="Password">
        <form wire:submit="changePassword" novalidate class="flex max-w-xs flex-col gap-4">
            <x-ui.input label="Current password" name="current_password" type="password" autocomplete="current-password" wire:model="current_password" required />
            <x-ui.input label="New password" name="password" type="password" autocomplete="new-password" wire:model="password" required hint="At least 10 characters with letters and numbers" />
            <x-ui.input label="Repeat new password" name="password_confirmation" type="password" autocomplete="new-password" wire:model="password_confirmation" required />
            <x-ui.button type="submit" loading="changePassword">Change password</x-ui.button>
        </form>
    </x-ui.card>

    <x-ui.card title="Theme">
        <fieldset>
            <legend class="sr-only">Theme</legend>
            <div class="grid gap-2.5 sm:grid-cols-3">
                @foreach ($themes as $option)
                    <label class="flex min-h-control-lg cursor-pointer items-center gap-2.5 rounded-control border border-control px-3 text-sm font-semibold has-checked:border-brand has-checked:bg-brand-soft has-checked:text-brand-ink">
                        <input type="radio" name="theme" value="{{ $option->value }}" wire:model.live="theme" class="size-4 accent-brand">{{ $option->label() }}
                    </label>
                @endforeach
            </div>
        </fieldset>
    </x-ui.card>
</div>

<x-layout.guest title="Two-step sign-in">
    <div x-data="{ recovery: @js($errors->has('recovery_code')) }" class="flex flex-col gap-4">
        <p class="text-sm text-muted" x-text="recovery ? 'Enter one of the recovery codes you saved when you set this up.' : 'Enter the 6-digit code from your authenticator app.'"></p>
        <form method="post" action="{{ route('two-factor.login.store') }}" class="flex flex-col gap-4">
            @csrf
            <div x-show="! recovery">
                <x-ui.input label="Code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" autofocus x-bind:disabled="recovery" />
            </div>
            <div x-show="recovery" x-cloak>
                <x-ui.input label="Recovery code" name="recovery_code" autocomplete="off" x-bind:disabled="! recovery" />
            </div>
            <x-ui.submit busy="Checking…">Continue</x-ui.submit>
        </form>
        <button type="button" x-on:click="recovery = ! recovery" class="self-start text-sm font-semibold text-brand-ink underline-offset-4 hover:underline" x-text="recovery ? 'Use the authenticator app' : 'Lost your phone? Use a recovery code'"></button>
    </div>
</x-layout.guest>

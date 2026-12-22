<x-layout.guest title="Confirm it's you">
    <p class="text-sm text-muted">Enter your password to continue.</p>
    <form method="post" action="{{ route('password.confirm.store') }}" class="flex flex-col gap-4">
        @csrf
        <x-ui.input label="Password" name="password" type="password" required autofocus autocomplete="current-password" />
        <x-ui.submit busy="Checking…">Continue</x-ui.submit>
    </form>
</x-layout.guest>

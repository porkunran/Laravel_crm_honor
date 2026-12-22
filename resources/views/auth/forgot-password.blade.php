<x-layout.guest title="Reset your password">
    <p class="text-sm text-muted">Enter your email and we'll send you a link to choose a new password.</p>
    <form method="post" action="{{ route('password.email') }}" class="flex flex-col gap-4">
        @csrf
        <x-ui.input label="Email" name="email" type="email" :value="old('email')" required autofocus autocomplete="username" />
        <x-ui.submit busy="Sending…">Send link</x-ui.submit>
    </form>
    <a href="{{ route('login') }}" class="self-start text-sm font-semibold text-brand-ink underline-offset-4 hover:underline">Back to sign in</a>
</x-layout.guest>

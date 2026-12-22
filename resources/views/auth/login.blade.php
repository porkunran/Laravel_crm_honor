<x-layout.guest title="Sign in">
    <form method="post" action="{{ route('login.store') }}" class="flex flex-col gap-4">
        @csrf
        <x-ui.input label="Email" name="email" type="email" :value="old('email')" required autofocus autocomplete="username" />
        <x-ui.input label="Password" name="password" type="password" required autocomplete="current-password" />
        <x-ui.submit busy="Signing in…">Sign in</x-ui.submit>
    </form>
    <a href="{{ route('password.request') }}" class="self-start text-sm font-semibold text-brand-ink underline-offset-4 hover:underline">Forgot password?</a>
</x-layout.guest>

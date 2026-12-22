<x-layout.guest title="Choose a password">
    <form method="post" action="{{ route('password.update') }}" class="flex flex-col gap-4">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <x-ui.input label="Email" name="email" type="email" :value="old('email', $request->query('email'))" required autocomplete="username" />
        <x-ui.input label="New password" name="password" type="password" required autofocus autocomplete="new-password" hint="At least 10 characters with letters and numbers" />
        <x-ui.input label="Repeat new password" name="password_confirmation" type="password" required autocomplete="new-password" />
        <x-ui.submit>Save password</x-ui.submit>
    </form>
</x-layout.guest>

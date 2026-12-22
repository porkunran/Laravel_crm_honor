@props(['title' => null, 'theme' => null])
@php $theme = ($theme ?? auth()->user()?->theme ?? \App\Enums\Theme::System)->value; @endphp
<!DOCTYPE html>
<html lang="en" data-theme="{{ $theme }}" @class(['dark' => $theme === 'dark'])>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @auth<meta name="user-id" content="{{ auth()->id() }}">@endauth
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#4f46e5">
    <title>{{ $title ? "{$title} · " : '' }}{{ config('app.name') }}</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/icons/icon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/icons/icon-180.png">
    <script>
        // Set before the first paint so a dark device never flashes white.
        (() => {
            const root = document.documentElement, dark = matchMedia('(prefers-color-scheme: dark)');
            const apply = () => root.classList.toggle('dark', root.dataset.theme === 'dark' || (root.dataset.theme === 'system' && dark.matches));
            apply();
            dark.addEventListener('change', apply);
            window.addEventListener('theme-changed', (event) => { root.dataset.theme = event.detail.theme; apply(); });
        })();
    </script>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body>
    {{ $slot }}
    <x-ui.snackbars />
    @livewireScripts
</body>
</html>

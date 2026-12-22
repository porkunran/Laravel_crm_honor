{{-- Self-contained on purpose: no database, session or built assets, so it still renders when those are the problem. --}}
@php
    $contact = rescue(fn () => app(\App\Domain\Support\Settings::class)->string('support.contact'), '', false);
    $theme = rescue(fn () => auth()->user()?->theme->value, null, false) ?? 'system';
@endphp
<!DOCTYPE html>
<html lang="en" data-theme="{{ $theme }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <style>
        :root { --bg: #f6f7fb; --card: #fff; --line: #e4e7ee; --ink: #111827; --muted: #5b6474; --soft: #eef2ff; --accent: #3730a3 }
        [data-theme="dark"] { --bg: #0d1117; --card: #161b26; --line: #2c3445; --ink: #f1f3f8; --muted: #a3adbf; --soft: #252a52; --accent: #b4bcff; color-scheme: dark }
        @media (prefers-color-scheme: dark) { [data-theme="system"] { --bg: #0d1117; --card: #161b26; --line: #2c3445; --ink: #f1f3f8; --muted: #a3adbf; --soft: #252a52; --accent: #b4bcff; color-scheme: dark } }
        * { box-sizing: border-box }
        body { margin: 0; min-height: 100dvh; display: grid; place-items: center; padding: 16px; background: var(--bg); color: var(--ink); font: 15px/1.5 Inter, system-ui, sans-serif }
        main { width: 100%; max-width: 420px; background: var(--card); border: 1px solid var(--line); border-radius: 16px; padding: 32px 24px; text-align: center }
        .icon { width: 56px; height: 56px; margin: 0 auto 16px; border-radius: 50%; background: var(--soft); color: var(--accent); display: grid; place-items: center }
        h1 { margin: 0 0 8px; font-size: 20px }
        p { margin: 0 0 8px; color: var(--muted) }
        .ref { font-variant-numeric: tabular-nums; font-size: 13px }
        .actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; margin-top: 20px }
        .actions a { min-height: 44px; display: inline-flex; align-items: center; padding: 0 18px; border-radius: 12px; border: 1px solid var(--line); color: var(--ink); font-weight: 600; text-decoration: none }
        .actions a:first-child { background: #4f46e5; border-color: #4f46e5; color: #fff }
        a:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px }
    </style>
</head>
<body>
    <main>
        <div class="icon"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 9v4M12 17h.01M10.3 4l-8 14A2 2 0 004 21h16a2 2 0 001.700-3l-8-14a2 2 0 00-3.400 0" /></svg></div>
        <h1>@yield('title')</h1>
        @yield('message')
        @if ($contact)<p>Need help? Contact {{ $contact }}.</p>@endif
        <div class="actions">@yield('actions')</div>
    </main>
</body>
</html>

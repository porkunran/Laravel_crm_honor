{{-- Shown inside other websites, so no menu, no session and no Livewire. It also works without JavaScript. --}}
@php
    $sent ??= false; $closed ??= false; $problems ??= []; $siteKey ??= null;
@endphp
<!DOCTYPE html>
<html lang="en" @class(['dark' => $isDark])>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Enquiry · {{ $company }}</title>
    @fonts
    @vite('resources/css/app.css')
    @if ($siteKey)<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>@endif
</head>
<body class="bg-surface">
    <main id="enquiry" class="mx-auto flex max-w-xl flex-col gap-4 p-4 text-ink">
        @if ($sent)
            <div role="status" tabindex="-1" class="flex flex-col items-center gap-2 py-8 text-center">
                <span class="flex size-12 items-center justify-center rounded-full bg-success-soft text-success-ink"><x-ui.icon name="check" /></span>
                <h1 class="text-lg font-bold">Thank you</h1>
                <p class="text-sm text-muted">We have your enquiry and will call you soon.</p>
            </div>
        @elseif ($closed)
            <p role="status" class="py-8 text-center text-sm">This form is closed at the moment. Please call us instead.</p>
        @else
            @if ($problems)
                <div role="alert" class="rounded-control border border-danger-line bg-danger-soft px-3.5 py-3 text-[13px] text-danger-ink">{{ $problems['form'] ?? 'Please correct the fields marked below.' }}</div>
            @endif
            <form method="post" action="{{ route('enquiry-form') }}" novalidate class="flex flex-col gap-4">
                <input type="hidden" name="token" value="{{ $token }}">
                @foreach ($hidden as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                <div class="absolute -left-[9999px]" aria-hidden="true"><label>Leave this empty<input type="text" name="fax_number" tabindex="-1" autocomplete="off"></label></div>

                <x-ui.input label="Name" name="name" required autocomplete="name" maxlength="100" value="{{ $typed['name'] }}" :error="$problems['name'] ?? null" />
                <x-ui.input label="Mobile" name="mobile" type="tel" inputmode="tel" required autocomplete="tel" maxlength="30" value="{{ $typed['mobile'] }}" :error="$problems['mobile'] ?? null" />
                <x-ui.input label="Email" name="email" type="email" optional autocomplete="email" maxlength="255" value="{{ $typed['email'] }}" :error="$problems['email'] ?? null" />
                @if ($projects)<x-ui.select label="Project" name="project" optional placeholder="Not sure yet" :options="array_combine($projects, $projects)" :value="$typed['project']" :error="$problems['project'] ?? null" />@endif
                <x-ui.input label="Budget" name="budget" optional autocomplete="off" maxlength="60" placeholder="45 L to 60 L" value="{{ $typed['budget'] }}" :error="$problems['budget'] ?? null" />
                <x-ui.textarea label="Message" name="message" optional rows="3" maxlength="2000" :value="$typed['message']" :error="$problems['message'] ?? null" />

                @if ($siteKey)<div class="cf-turnstile" data-sitekey="{{ $siteKey }}" data-theme="{{ $isDark ? 'dark' : 'light' }}" data-size="flexible"></div>@endif
                <button type="submit" class="inline-flex min-h-control-lg items-center justify-center rounded-control bg-brand px-5 text-[15px] font-semibold text-on-brand hover:bg-brand-hover disabled:opacity-60">Send enquiry</button>
                <p class="text-xs text-muted">{{ $company }} uses these details only to answer your enquiry.</p>
            </form>
        @endif
    </main>
    <script>
        // Tells the page around us how tall the form is. Only a height is sent, so any website may receive it.
        (() => {
            const tell = () => parent !== window && parent.postMessage({ enquiryForm: document.getElementById('enquiry').offsetHeight }, '*');
            new ResizeObserver(tell).observe(document.getElementById('enquiry'));
            document.querySelector('form')?.addEventListener('submit', (event) => { const button = event.target.querySelector('[type=submit]'); button.disabled = true; button.textContent = 'Sending…'; });
            // Coming back with the Back button must not leave the button locked.
            window.addEventListener('pageshow', (event) => event.persisted && location.reload());
            (document.querySelector('[aria-invalid=true]') ?? (document.querySelector('[role=status][tabindex]')))?.focus({ preventScroll: true });
        })();
    </script>
</body>
</html>

@props(['title'])
<x-layout.base :$title>
    <x-ui.connection-banners />
    <main class="mx-auto flex min-h-dvh w-full max-w-sm flex-col justify-center gap-6 px-4 py-10">
        <div class="flex items-center gap-3">
            <span class="flex size-10 items-center justify-center rounded-control bg-brand text-lg font-bold text-on-brand">H</span>
            <span class="text-lg font-bold">{{ app(\App\Domain\Support\Settings::class)->string('company.name') }}</span>
        </div>
        <x-ui.card as="div" class="flex flex-col gap-5">
            <h1 class="text-xl font-bold">{{ $title }}</h1>
            @if (session('status'))<x-ui.banner type="info">{{ session('status') }}</x-ui.banner>@endif
            {{ $slot }}
        </x-ui.card>
    </main>
</x-layout.base>

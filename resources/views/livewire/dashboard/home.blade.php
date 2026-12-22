<div class="flex flex-col gap-5">
    <x-layout.page-header :title="'Hello, '.$user->name" :description="now()->format('l, d/m/Y')" />

    @if ($steps)
        @php $done = collect($steps)->where('done', true)->count(); @endphp
        <x-ui.card title="Set up your team">
            <x-slot:actions><span class="num text-sm text-muted">{{ $done }} of {{ count($steps) }} done</span></x-slot:actions>
            <ul class="divide-y divide-line">
                @foreach ($steps as $step)
                    <li class="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
                        <span @class(['flex size-8 shrink-0 items-center justify-center rounded-full', 'bg-success-soft text-success-ink' => $step['done'], 'border border-control' => ! $step['done']])>
                            @if ($step['done'])<x-ui.icon name="check" class="size-4" />@endif
                            <span class="sr-only">{{ $step['done'] ? 'Done' : 'To do' }}</span>
                        </span>
                        <div class="flex-1"><p class="text-sm font-semibold">{{ $step['title'] }}</p><p class="text-xs text-muted">{{ $step['text'] }}</p></div>
                        @unless ($step['done'])<x-ui.button size="sm" variant="secondary" :aria-label="'Start: '.$step['title']" :href="$step['route']">Start</x-ui.button>@endunless
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    @else
        <x-ui.card as="div">
            <x-ui.empty-state title="Your account is ready" icon="check">
                Your leads and follow-ups will appear here.
                <x-slot:action><x-ui.button variant="secondary" :href="route('security')">Security and theme</x-ui.button></x-slot:action>
            </x-ui.empty-state>
        </x-ui.card>
    @endif
</div>

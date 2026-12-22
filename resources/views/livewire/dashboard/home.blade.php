<div class="flex flex-col gap-5" wire:poll.30s>
    <x-layout.page-header :title="'Hello, '.$user->name" :description="now()->format('l, d/m/Y')" />

    @if ($waiting)
        <x-ui.banner type="info" icon="bell"><b>Welcome back.</b> {{ trans_choice('{1} 1 alert is waiting for you.|[2,*] :count alerts are waiting for you.', $waiting) }}
            <x-slot:action><x-ui.button size="sm" :href="route('notifications')">See {{ $waiting === 1 ? 'it' : 'them' }}</x-ui.button></x-slot:action></x-ui.banner>
    @endif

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
    @endif

    @if ($attention)
        <x-ui.card title="Needs attention">
            <ul class="divide-y divide-line">
                @foreach ($attention as [$label, $count, $href, $colour])
                    <li><a href="{{ $href }}" class="flex min-h-control items-center gap-3 py-1.5 text-sm hover:underline"><span aria-hidden="true" @class(['size-2.5 rounded-full', 'bg-danger' => $colour === 'danger', 'bg-warning' => $colour === 'warning', 'bg-control' => $colour === 'neutral'])></span><span class="flex-1">{{ $label }}</span><span class="num font-bold">{{ $count }}</span></a></li>
                @endforeach
            </ul>
        </x-ui.card>
    @endif

    <x-ui.card title="Today's follow-ups">
        <x-slot:actions>@if ($todayTotal)<a href="{{ route('follow-ups') }}" class="num text-[13px] font-semibold text-brand-ink underline underline-offset-2">See all {{ $todayTotal }}</a>@endif</x-slot:actions>
        @if ($followUps->isEmpty())
            <x-ui.empty-state :title="$openLeads ? 'Nothing due today' : 'No leads yet'" icon="check">{{ $openLeads ? 'You are up to date.' : 'Your leads and follow-ups will appear here.' }}
                <x-slot:action><x-ui.button icon="plus" :href="route('leads.create')">Add lead</x-ui.button></x-slot:action></x-ui.empty-state>
        @else
            <ul class="flex flex-col gap-2">@foreach ($followUps as $followUp)<x-crm.follow-up-row wire:key="follow-up-{{ $followUp->id }}" :$followUp />@endforeach</ul>
        @endif
    </x-ui.card>

    <x-crm.add-lead />
    <x-crm.sheets />
</div>

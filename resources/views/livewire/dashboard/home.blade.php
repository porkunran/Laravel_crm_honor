@use(App\Domain\Reports\Period)
@use(App\Domain\Reports\RecordLink)
@use(App\Domain\Support\DateText)
@use(App\Enums\Measure)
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

    <x-crm.report-filters :$options :period="$shown" :compare-with="$before" />
    <x-crm.kpi-row :$cards />

    <div class="grid items-start gap-5 lg:grid-cols-2">
        <div class="flex min-w-0 flex-col gap-5">
    @if ($attention)
        <x-ui.card title="Needs attention">
            <ul class="divide-y divide-line">
                @foreach ($attention as [$label, $count, $href, $colour])
                    <li><a href="{{ $href }}" class="flex min-h-control items-center gap-3 py-1.5 text-sm hover:underline"><span aria-hidden="true" @class(['size-2.5 rounded-full', 'bg-danger' => $colour === 'danger', 'bg-warning' => $colour === 'warning', 'bg-brand' => $colour === 'brand', 'bg-control' => $colour === 'neutral'])></span><span class="flex-1">{{ $label }}</span><span class="num font-bold">{{ $count }}</span></a></li>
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

        </div>
        <div class="flex min-w-0 flex-col gap-5">
            @if ($urgent?->isNotEmpty())
                <x-ui.card title="Waiting too long for a first call">
                    <x-slot:actions><a href="{{ route('leads.index', ['show' => 'late']) }}" class="text-[13px] font-semibold text-brand-ink underline underline-offset-2">See all</a></x-slot:actions>
                    <ul class="divide-y divide-line">
                        @foreach ($urgent as $lead)
                            <li wire:key="urgent-{{ $lead->id }}"><a href="{{ route('leads.show', $lead) }}" class="flex min-h-control items-center gap-3 py-2 text-sm hover:underline"><span class="min-w-0 flex-1"><span class="block truncate font-semibold">{{ $lead->customer->name }}</span><span class="block truncate text-xs text-muted">{{ $lead->projectName() }} · {{ $lead->owner->name ?? 'No owner' }}</span></span><span class="num shrink-0 text-xs font-semibold text-danger-ink">due {{ DateText::relative($lead->first_response_due_at) }}</span></a></li>
                        @endforeach
                    </ul>
                </x-ui.card>
            @endif
            <x-ui.card :title="$isManager ? 'How far leads got' : 'My leads, step by step'"><x-crm.funnel :steps="$funnel" :$scope :period="$shown" /></x-ui.card>
            <x-ui.card title="Leads by source"><x-crm.source-bars :rows="$sources" :$scope :period="$shown" /></x-ui.card>
        </div>
    </div>

    @if (count($days) > 1)
        <x-ui.card as="div">
            <x-ui.chart :label="$shown->days() > 45 ? 'New leads by week' : 'New leads by day'" :height="180"
                :series="collect($days)->mapWithKeys(fn ($numbers, $day) => [\Carbon\CarbonImmutable::parse($day)->format('d M') => $numbers->get(Measure::Leads)])->all()"
                :links="collect($days)->map(fn ($numbers, $day) => RecordLink::to(Measure::Leads, $scope, $shown->days() > 45 ? Period::week(\Carbon\CarbonImmutable::parse($day)) : Period::day(\Carbon\CarbonImmutable::parse($day))))->all()" />
        </x-ui.card>
    @endif

    @if ($isManager)
        <section class="flex flex-col gap-3" aria-labelledby="people-title">
            <h2 id="people-title" class="text-base font-semibold">By executive</h2>
            <x-crm.people-table :rows="$people" :$scope :period="$shown" :$overdueBy />
        </section>
    @endif

    @if ($health)
        <x-ui.card title="Integrations">
            <x-slot:actions><a href="{{ route('settings.integrations') }}" class="text-[13px] font-semibold text-brand-ink underline underline-offset-2">Open</a></x-slot:actions>
            <ul class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                @foreach ($health['integrations'] as $integration)
                    <li class="flex min-h-9 items-center gap-2.5"><x-ui.icon :name="$integration->kind->icon()" class="size-4.5 text-muted" /><span class="min-w-0 flex-1"><span class="block">{{ $integration->kind->label() }}</span><span class="num block text-xs text-muted">{{ $integration->last_event_at ? 'Last lead or message '.DateText::moment($integration->last_event_at) : 'Nothing received yet' }}</span></span>
                        <x-ui.badge :colour="$integration->hasProblem() ? 'danger' : ($integration->is_enabled ? 'success' : 'neutral')">{{ $integration->hasProblem() ? 'Problem' : ($integration->is_enabled ? 'Working' : 'Off') }}</x-ui.badge></li>
                @endforeach
                <li class="flex min-h-9 items-center gap-2.5"><x-ui.icon name="download" class="size-4.5 text-muted" /><span class="min-w-0 flex-1"><span class="block">Last Excel import</span><span class="num block truncate text-xs text-muted">{{ $health['import'] ? $health['import']->original_name.', '.DateText::moment($health['import']->finished_at) : 'None yet' }}</span></span></li>
                <li class="flex min-h-9 items-center gap-2.5"><x-ui.icon name="mail" class="size-4.5 text-muted" /><span class="min-w-0 flex-1"><span class="block">Last report email</span><span class="num block text-xs text-muted">{{ $health['report'] ? ucfirst($health['report']->kind).', '.DateText::moment(\Carbon\CarbonImmutable::parse($health['report']->sent_at)).', to '.$health['report']->recipients : 'None yet' }}</span></span></li>
                @php $lateBackup = $health['backup'] === null || $health['backup']->lt(now()->subHours(26)); @endphp
                <li class="flex min-h-9 items-center gap-2.5"><x-ui.icon name="download" class="size-4.5 text-muted" /><span class="min-w-0 flex-1"><span class="block">Last backup</span><span class="num block text-xs text-muted">{{ $health['backup'] ? DateText::moment($health['backup']) : 'None yet. Set up the nightly backup, see the deploy guide.' }}</span></span>
                    <x-ui.badge :colour="$lateBackup ? 'danger' : 'success'">{{ $lateBackup ? 'Late' : 'Done' }}</x-ui.badge></li>
            </ul>
        </x-ui.card>
    @endif

    <x-crm.add-lead />
    <x-crm.sheets />
</div>

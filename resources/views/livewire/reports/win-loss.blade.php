@use(App\Domain\Reports\Change)
@use(App\Domain\Reports\Numbers)
@use(App\Domain\Reports\Period)
@use(App\Domain\Reports\RecordLink)
@use(App\Enums\Measure)
@use(Carbon\CarbonImmutable)
@php
    // The last month on show stops where the chosen period stops, so its numbers and lists agree.
    $reasonMonth = fn (string $month) => new Period(CarbonImmutable::parse($month), CarbonImmutable::parse($month)->endOfMonth()->startOfDay()->min($shown->to), 'month');
@endphp
<div class="flex flex-col gap-5">
    <x-layout.page-header title="Reports" />
    <x-crm.report-tabs current="reports.win-loss" />
    <x-crm.report-filters :$options :period="$shown" :compare-with="$before" />

    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        @foreach ([['Won', Measure::Won], ['Lost', Measure::Lost]] as [$label, $measure])
            <x-ui.kpi-card :$label :value="number_format($total->get($measure))" :href="RecordLink::to($measure, $scope, $shown)" />
        @endforeach
        <x-ui.kpi-card label="Win rate" :value="Numbers::percentText($total->winRate())" :href="RecordLink::to(Measure::Won, $scope, $shown)" delta="of leads won or lost" />
        <x-ui.kpi-card label="Usual time to book" :value="$daysToBook === null ? '–' : $daysToBook.' '.Str::plural('day', $daysToBook)" :href="RecordLink::to(Measure::Bookings, $scope, $shown)" delta="from enquiry to booking" />
    </div>

    <x-ui.card title="Top 3 reasons we lost leads">
        @if ($reasons)
            <ol class="grid gap-3 md:grid-cols-3">
                @foreach (array_slice($reasons, 0, 3) as $place => $row)
                    @php $change = Change::between($row['count'], $row['before'], moreIsBetter: false); @endphp
                    <li><a href="{{ RecordLink::to(Measure::Lost, $scope, $shown, ['reason' => $row['id']]) }}" class="flex h-full items-start gap-3 rounded-control bg-sunken p-3.5 hover:underline"><span class="num text-2xl font-bold text-muted">{{ $place + 1 }}</span><span class="min-w-0"><span class="block font-semibold">{{ $row['name'] }}</span><span class="num block text-[13px]">{{ $row['count'] }} leads, {{ Numbers::percentText($row['percent']) }}</span><span @class(['num block text-xs font-semibold', 'text-success-ink' => $change->isGood === true, 'text-danger-ink' => $change->isGood === false, 'text-muted' => $change->isGood === null])>{{ ['up' => '▲ ', 'down' => '▼ '][$change->direction] ?? '' }}{{ $change->text }} (was {{ $row['before'] }})</span></span></a></li>
                @endforeach
            </ol>
        @else<p class="py-4 text-center text-sm text-muted">No leads lost in this period</p>@endif
    </x-ui.card>

    <section class="flex flex-col gap-3"><h2 class="text-base font-semibold">Success by project</h2>
        <x-ui.table label="Success by project" :columns="['Project', 'Leads', 'Visits', 'Won', 'Lost', 'Win rate', 'Change']">
            @forelse ($projects as $row)
                @php $change = Change::points($row['numbers']->winRate(), $row['before']?->winRate()); @endphp
                <tr><td class="whitespace-nowrap font-semibold">{{ $row['name'] }}</td>
                    @foreach ([Measure::Leads, Measure::VisitsDone, Measure::Won, Measure::Lost] as $measure)<td><x-crm.count :numbers="$row['numbers']" :$measure :$scope :period="$shown" :project="$row['id']" /></td>@endforeach
                    <td class="num font-semibold">{{ Numbers::percentText($row['numbers']->winRate()) }}</td>
                    <td @class(['num whitespace-nowrap text-xs font-semibold', 'text-success-ink' => $change->isGood === true, 'text-danger-ink' => $change->isGood === false, 'text-muted' => $change->isGood === null])>{{ ['up' => '▲ ', 'down' => '▼ '][$change->direction] ?? '' }}{{ $change->text }}</td></tr>
            @empty<tr><td colspan="7" class="text-center text-muted">Nothing in this period</td></tr>@endforelse
        </x-ui.table>
    </section>

    <div class="grid items-start gap-5 lg:grid-cols-2">
        <x-ui.card title="Where leads stop"><x-crm.funnel :steps="$funnel" :$scope :period="$shown" :$weakest />
            @if ($weakest !== null)<p class="num mt-3 text-[13px]"><b>{{ Numbers::percentText(100 - $funnel[$weakest]['kept']) }}</b> of leads that reached “{{ $funnel[$weakest - 1]['label'] }}” did not reach “{{ $funnel[$weakest]['label'] }}”.</p>@endif</x-ui.card>
        <x-ui.card title="What visitors object to">
            @if ($objections)<x-ui.bars label="Objections" :max="$objections[0]['visits']" :rows="collect($objections)->map(fn ($row) => ['label' => $row['name'], 'value' => $row['count'], 'note' => 'of '.$row['visits'].' visits', 'href' => RecordLink::to(Measure::VisitsDone, $scope, $shown, ['objection' => $row['id']])])->all()" />
            @else<p class="py-4 text-center text-sm text-muted">No objections noted in this period</p>@endif
        </x-ui.card>
    </div>

    <section class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="text-base font-semibold">Lost reasons, split</h2>
            <label><span class="sr-only">Split by</span><select wire:model.live="split" class="control">@foreach (\App\Queries\WinLossReport::SPLITS as $key => $label)<option value="{{ $key }}">By {{ mb_strtolower($label) }}</option>@endforeach</select></label></div>
        <x-ui.table label="Lost reasons, split" :columns="[\App\Queries\WinLossReport::SPLITS[$splitBy], 'Lost', 'Main reasons']">
            @forelse ($splits as $row)
                <tr><td class="font-semibold">{{ $row['name'] }}</td><td><a class="num font-semibold hover:underline" href="{{ RecordLink::to(Measure::Lost, $scope, $shown, [$splitBy => $row['id']]) }}">{{ $row['count'] }}</a></td>
                    <td><ul class="flex flex-wrap gap-x-4 gap-y-1">@foreach ($row['reasons'] as $reason)<li><a class="num whitespace-nowrap hover:underline" href="{{ RecordLink::to(Measure::Lost, $scope, $shown, [$splitBy => $row['id'], 'reason' => $reason['id']]) }}">{{ $reason['name'] }} <b>{{ $reason['count'] }}</b> <span class="text-muted">{{ Numbers::percentText($reason['percent']) }}</span></a></li>@endforeach</ul></td></tr>
            @empty<tr><td colspan="3" class="text-center text-muted">No leads lost in this period</td></tr>@endforelse
        </x-ui.table>
    </section>

    <x-ui.card title="What customers wanted that we did not have">
        @if ($gaps)
            <p class="mb-2 text-[13px] text-muted">Leads lost as “No matching project”. A customer who named two areas is in both rows.</p>
            <x-ui.bars label="Demand gap" :rows="collect($gaps)->map(fn ($row) => ['label' => $row['name'], 'value' => $row['count'], 'href' => RecordLink::to(Measure::Lost, $scope, $shown, ['reason' => $noProject, 'place' => $row['place'], 'bhk' => $row['bhk'], 'band' => $row['band']])])->all()" />
        @else<p class="py-4 text-center text-sm text-muted">No leads were lost for want of a project</p>@endif
    </x-ui.card>

    <x-ui.card title="What wins">
        <div class="grid gap-x-8 gap-y-5 md:grid-cols-2">
            @foreach ($patterns as $label => [$fact, $rows])
                <div><h3 class="mb-1 text-[13px] font-semibold">{{ $label }}</h3>
                    @if ($rows)<x-ui.bars :$label :max="100" colour="bg-chart-2" :rows="collect($rows)->map(fn ($row) => ['label' => $row['name'], 'value' => $row['rate'], 'text' => Numbers::percentText($row['rate']), 'note' => $row['won'].' of '.$row['closed'], 'href' => RecordLink::to(Measure::Won, $scope, $shown, [$fact->value => $row['id']])])->all()" />
                    @else<p class="text-sm text-muted">No closed leads in this period</p>@endif</div>
            @endforeach
        </div>
    </x-ui.card>

    <section class="flex flex-col gap-3"><h2 class="text-base font-semibold">Month by month</h2>
        <x-ui.table label="Month by month" :columns="['', ...array_map(fn ($month) => CarbonImmutable::parse($month)->format('M y'), array_keys($months))]">
            <tr><th scope="row" class="whitespace-nowrap px-4 py-3 font-semibold">Win rate</th>@foreach ($months as $numbers)<td class="num">{{ Numbers::percentText($numbers->winRate()) }}</td>@endforeach</tr>
            @foreach ([Measure::Won, Measure::Lost] as $measure)
                <tr><th scope="row" class="whitespace-nowrap px-4 py-3 font-semibold">{{ $measure->label() }}</th>@foreach ($months as $month => $numbers)<td><x-crm.count :$numbers :$measure :$scope :period="$reasonMonth($month)" /></td>@endforeach</tr>
            @endforeach
            @foreach ($reasonTrend['reasons'] as $reason)
                <tr><th scope="row" class="px-4 py-3 pl-8 font-normal">{{ $reason['name'] }}</th>@foreach ($reason['counts'] as $index => $count)<td class="num">@if ($count)<a class="hover:underline" href="{{ RecordLink::to(Measure::Lost, $scope, $reasonMonth($reasonTrend['months'][$index]), ['reason' => $reason['id']]) }}">{{ $count }}</a>@else<span class="text-muted">0</span>@endif</td>@endforeach</tr>
            @endforeach
        </x-ui.table>
    </section>
</div>

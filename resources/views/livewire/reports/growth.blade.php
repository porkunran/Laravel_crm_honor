@use(App\Domain\Reports\Change)
@use(App\Domain\Reports\Numbers)
@use(App\Domain\Reports\RecordLink)
@use(App\Domain\Support\Money)
@use(App\Enums\Measure)
@php $names = ['day' => 'day', 'week' => 'week', 'month' => 'month']; @endphp
<div class="flex flex-col gap-5">
    <x-layout.page-header title="Reports" />
    <x-crm.report-tabs current="reports" />

    <div class="flex flex-wrap items-center gap-2">
        <x-ui.segments label="Report" name="tab" :options="\App\Livewire\Reports\Growth::TABS" wire:model.live="tab" class="max-sm:w-full" />
        <div class="flex items-center max-sm:w-full max-sm:justify-between">
            <x-ui.icon-button icon="chevron-left" :label="'Previous '.$names[$unit]" wire:click="shift(-1)" />
            <h2 class="num min-w-40 text-center text-sm font-semibold" aria-live="polite">{{ $period->label() }}</h2>
            <x-ui.icon-button icon="chevron-right" :label="'Next '.$names[$unit]" wire:click="shift(1)" :disabled="$isLatest" />
        </div>
        <div class="flex flex-1 gap-2 sm:justify-end">
            <label class="flex-1 sm:max-w-48"><span class="sr-only">Compare with</span><select wire:model.live="compare" class="control"><option value="previous">vs {{ $names[$unit] }} before</option><option value="last_year">vs last year</option></select></label>
            <label class="flex-1 sm:max-w-48"><span class="sr-only">Project</span><select wire:model.live="project" class="control"><option value="">All projects</option>@foreach ($projects as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
        </div>
    </div>
    <p class="num -mt-3 text-xs text-muted">Compared with {{ $before->label() }}</p>

    <x-crm.kpi-row :$cards />

    <x-ui.card title="What changed">
        <div class="grid gap-4 text-sm md:grid-cols-3">
            @foreach (['improved' => ['Improved', 'arrow-up', 'text-success-ink'], 'declined' => ['Declined', 'arrow-down', 'text-danger-ink'], 'watch' => ['Watch', 'alert', 'text-warning-ink']] as $key => [$label, $icon, $colour])
                <div><h3 class="mb-1 flex items-center gap-1.5 text-[13px] font-semibold {{ $colour }}"><x-ui.icon :name="$icon" class="size-4" />{{ $label }}</h3>
                    @if ($changes[$key])<ul class="num flex flex-col gap-1">@foreach ($changes[$key] as $line)<li>{{ $line }}</li>@endforeach</ul>@else<p class="text-muted">Nothing to report</p>@endif</div>
            @endforeach
        </div>
    </x-ui.card>

    <div class="grid gap-5 lg:grid-cols-2">
        @foreach ([[Measure::Leads, 1], [Measure::Bookings, 2]] as [$measure, $colour])
            <x-ui.card as="div" class="min-w-0"><x-ui.chart :label="$measure->label()" :$colour :series="collect($trend)->mapWithKeys(fn ($row) => [$row['name'] => $row['numbers']->get($measure)])->all()" :links="collect($trend)->map(fn ($row) => RecordLink::to($measure, $scope, $row['period']))->all()" /></x-ui.card>
        @endforeach
    </div>

    <x-ui.table :label="'Numbers by '.$names[$unit]" :columns="[ucfirst($names[$unit]), 'Leads', 'Visits', 'Bookings', 'Booking value', 'Conversion', 'Lost']">
        @foreach (array_reverse($trend) as $row)
            <tr>
                <td class="num whitespace-nowrap font-semibold">{{ $row['name'] }}</td>
                @foreach ([Measure::Leads, Measure::VisitsDone, Measure::Bookings] as $measure)<td><x-crm.count :numbers="$row['numbers']" :$measure :$scope :period="$row['period']" /></td>@endforeach
                <td class="num">{{ $row['numbers']->get(Measure::BookingValue) ? Money::short($row['numbers']->get(Measure::BookingValue)) : '–' }}</td>
                <td class="num">{{ Numbers::percentText($row['numbers']->conversion()) }}</td>
                <td><x-crm.count :numbers="$row['numbers']" :measure="Measure::Lost" :$scope :period="$row['period']" /></td>
            </tr>
        @endforeach
    </x-ui.table>

    <div class="grid items-start gap-5 lg:grid-cols-2">
        <x-ui.card title="How far leads got"><x-crm.funnel :steps="$funnel" :$scope :$period /></x-ui.card>
        <x-ui.card title="Lost leads by reason">
            @if ($reasons)
                <x-ui.bars label="Lost leads by reason" :rows="collect($reasons)->map(fn ($row) => ['label' => $row['name'], 'value' => $row['count'], 'note' => '· was '.$row['before'], 'href' => RecordLink::to(Measure::Lost, $scope, $period, ['reason' => $row['id']])])->all()" />
            @else<p class="py-4 text-center text-sm text-muted">No leads lost in this period</p>@endif
        </x-ui.card>
    </div>

    <section class="flex flex-col gap-3"><h2 class="text-base font-semibold">By source</h2>
        <x-ui.table label="By source" :columns="['Source', 'Leads', 'Change', 'Visits', 'Bookings', 'Conversion']">
            @forelse ($sources as $row)
                @php $change = Change::between($row['numbers']->get(Measure::Leads), $row['before']?->get(Measure::Leads)); @endphp
                <tr><td class="whitespace-nowrap font-semibold">{{ $row['name'] }}</td>
                    <td><x-crm.count :numbers="$row['numbers']" :measure="Measure::Leads" :$scope :$period :source="$row['id']" /></td>
                    <td @class(['num whitespace-nowrap text-xs font-semibold', 'text-success-ink' => $change->isGood === true, 'text-danger-ink' => $change->isGood === false, 'text-muted' => $change->isGood === null])>{{ ['up' => '▲ ', 'down' => '▼ '][$change->direction] ?? '' }}{{ $change->text }}</td>
                    <td><x-crm.count :numbers="$row['numbers']" :measure="Measure::VisitsDone" :$scope :$period :source="$row['id']" /></td>
                    <td><x-crm.count :numbers="$row['numbers']" :measure="Measure::Bookings" :$scope :$period :source="$row['id']" /></td>
                    <td class="num">{{ Numbers::percentText($row['numbers']->conversion()) }}</td></tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted">Nothing in this period</td></tr>
            @endforelse
        </x-ui.table>
    </section>

    <section class="flex flex-col gap-3"><h2 class="text-base font-semibold">By project</h2>
        <x-ui.table label="By project" :columns="['Project', 'Leads', 'Visits', 'Bookings', 'Booking value', 'Conversion']">
            @forelse ($byProject as $row)
                <tr><td class="whitespace-nowrap font-semibold">{{ $row['name'] }}</td>
                    @foreach ([Measure::Leads, Measure::VisitsDone, Measure::Bookings] as $measure)<td><x-crm.count :numbers="$row['numbers']" :$measure :$scope :$period :project="$row['id']" /></td>@endforeach
                    <td class="num">{{ $row['numbers']->get(Measure::BookingValue) ? Money::short($row['numbers']->get(Measure::BookingValue)) : '–' }}</td><td class="num">{{ Numbers::percentText($row['numbers']->conversion()) }}</td></tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted">Nothing in this period</td></tr>
            @endforelse
        </x-ui.table>
    </section>

    @if ($isManager)
        <section class="flex flex-col gap-3"><h2 class="text-base font-semibold">By executive</h2><x-crm.people-table :rows="$people" :$scope :$period /></section>
    @endif
    <p class="text-xs text-muted">Today's numbers refresh every 5 minutes. Conversion is bookings out of leads that were not disqualified. A cancelled booking still counts in the month it was made.</p>
</div>

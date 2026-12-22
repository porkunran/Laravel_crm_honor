{{-- Executives next to each other; every number opens its list. --}}
@props(['rows', 'scope', 'period', 'overdueBy' => null])
@use(App\Domain\Reports\Numbers)
@use(App\Domain\Reports\RecordLink)
@use(App\Domain\Support\Money)
@use(App\Enums\Measure)
@php
    $cell = fn (array $row, Measure $measure, ?string $text = null) => new \Illuminate\Support\HtmlString($row['numbers']->get($measure) === 0 && $text === null ? '<span class="num text-muted">0</span>'
        : '<a class="num font-semibold underline-offset-2 hover:underline" href="'.e(RecordLink::to($measure, $scope, $period, person: $row['id'])).'">'.e($text ?? number_format($row['numbers']->get($measure))).'</a>');
@endphp
@if (! $rows)
    <x-ui.card as="div"><p class="py-4 text-center text-sm text-muted">Nothing to compare in this period</p></x-ui.card>
@else
    <ul class="flex flex-col gap-2 md:hidden">
        @foreach ($rows as $row)
            <li class="rounded-card border border-line bg-surface p-3.5 shadow-card">
                <p class="font-semibold">{{ $row['name'] }}</p>
                <dl class="mt-2 grid grid-cols-3 gap-2 text-sm">
                    @foreach (['New leads' => $cell($row, Measure::Leads), 'In time' => Numbers::percentText($row['numbers']->inTime()), 'Visits' => $cell($row, Measure::VisitsDone), 'Bookings' => $cell($row, Measure::Bookings), 'Conversion' => Numbers::percentText($row['numbers']->conversion())] + ($overdueBy === null ? [] : ['Overdue now' => $overdueBy[$row['id']] ?? 0]) as $label => $value)<div><dt class="text-xs text-muted">{{ $label }}</dt><dd class="num font-semibold">{{ $value }}</dd></div>@endforeach
                </dl>
            </li>
        @endforeach
    </ul>
    <x-ui.table label="By executive" class="hidden md:block" :columns="array_filter(['Executive', 'New leads', 'Contacted in time', 'Visits', 'Bookings', 'Booking value', 'Conversion', $overdueBy === null ? null : 'Overdue now'])">
        @foreach ($rows as $row)
            <tr>
                <td class="font-semibold">{{ $row['name'] }}</td><td>{{ $cell($row, Measure::Leads) }}</td><td class="num">{{ Numbers::percentText($row['numbers']->inTime()) }}</td><td>{{ $cell($row, Measure::VisitsDone) }}</td><td>{{ $cell($row, Measure::Bookings) }}</td>
                <td class="num">{{ $row['numbers']->get(Measure::BookingValue) ? Money::short($row['numbers']->get(Measure::BookingValue)) : '–' }}</td><td class="num">{{ Numbers::percentText($row['numbers']->conversion()) }}</td>
                @if ($overdueBy !== null)<td @class(['num', 'font-semibold text-danger-ink' => ($overdueBy[$row['id']] ?? 0) > 0])>{{ $overdueBy[$row['id']] ?? 0 }}</td>@endif
            </tr>
        @endforeach
    </x-ui.table>
@endif

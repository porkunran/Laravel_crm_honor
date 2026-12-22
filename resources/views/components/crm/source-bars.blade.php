@props(['rows', 'scope', 'period'])
@use(App\Domain\Reports\RecordLink)
@use(App\Enums\Measure)
@php $rows = array_filter($rows, fn ($row) => $row['numbers']->get(Measure::Leads) > 0); @endphp
@if (! $rows)
    <p class="py-4 text-center text-sm text-muted">No leads in this period</p>
@else
    <x-ui.bars label="New leads by source" :rows="collect($rows)->map(fn ($row) => [
        'label' => $row['name'], 'value' => $row['numbers']->get(Measure::Leads), 'note' => ($booked = $row['numbers']->get(Measure::Bookings)) ? '· '.$booked.' booked' : null,
        'href' => RecordLink::to(Measure::Leads, $scope, $period, source: $row['id']),
    ])->all()" />
@endif

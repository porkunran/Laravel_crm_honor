{{-- How many leads reached each step. The weakest step is marked in words, not only by colour. --}}
@props(['steps', 'scope', 'period', 'weakest' => null])
@use(App\Domain\Reports\Numbers)
@use(App\Domain\Reports\RecordLink)
@use(App\Enums\Measure)
@if ($steps[0]['count'] === 0)
    <p class="py-4 text-center text-sm text-muted">No leads in this period</p>
@else
    <x-ui.bars label="Leads that reached each step" :max="$steps[0]['count']" :rows="collect($steps)->map(fn ($step, $index) => [
        'label' => $step['label'].($index === $weakest ? ' · weakest step' : ''), 'value' => $step['count'], 'note' => Numbers::percentText($step['percent']),
        'href' => RecordLink::to(Measure::ValidLeads, $scope, $period, ['reached' => $step['step']]), 'colour' => $index === $weakest ? 'bg-warning' : 'bg-chart-1',
    ])->all()" />
    <p class="mt-2 text-xs text-muted">Only leads that came in during this period. Bookings from earlier leads are not in here.</p>
@endif

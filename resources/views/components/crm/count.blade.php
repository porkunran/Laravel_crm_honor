{{-- One count that opens its list. --}}
@props(['numbers', 'measure', 'scope', 'period', 'facts' => [], 'project' => null, 'source' => null, 'person' => null])
@php $value = $numbers->get($measure); @endphp
@if ($value === 0)<span class="num text-muted">0</span>@else<a class="num font-semibold underline-offset-2 hover:underline" href="{{ \App\Domain\Reports\RecordLink::to($measure, $scope, $period, $facts, $project, $source, $person) }}">{{ number_format($value) }}</a>@endif

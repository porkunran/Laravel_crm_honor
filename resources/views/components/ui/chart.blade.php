{{-- One measure over time, drawn by ApexCharts. The numbers are also given as a table for screen readers. $series: [label => value]; $links opens a point's list. --}}
@props(['label', 'series', 'links' => [], 'colour' => 1, 'type' => 'area', 'height' => 160])
@php $config = ['label' => $label, 'names' => array_map(strval(...), array_keys($series)), 'values' => array_values($series), 'links' => array_values($links), 'colour' => (int) $colour, 'type' => $type, 'height' => (int) $height]; @endphp
<figure {{ $attributes->class('min-w-0') }} wire:key="chart-{{ md5((string) json_encode($config)) }}">
    <figcaption class="mb-1 text-[13px] font-semibold">{{ $label }}</figcaption>
    <div wire:ignore x-data="chart(@js($config))" aria-hidden="true" style="min-height: {{ $height }}px"></div>
    <table class="sr-only"><caption>{{ $label }}</caption><tbody>@foreach ($series as $name => $value)<tr><th scope="row">{{ $name }}</th><td>{{ $value }}</td></tr>@endforeach</tbody></table>
</figure>

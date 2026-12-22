{{-- Horizontal bars, each a link to its list. $rows: list of [label, value, href, note?]. --}}
@props(['rows', 'label', 'max' => null, 'colour' => 'bg-chart-1'])
@php $max = max(1, $max ?? collect($rows)->max('value')); @endphp
<ul {{ $attributes->class('flex flex-col gap-1') }} aria-label="{{ $label }}">
    @foreach ($rows as $row)
        <li>
            <a href="{{ $row['href'] }}" class="group flex flex-col gap-1 rounded-lg px-1.5 py-1.5 hover:bg-sunken">
                <span class="flex items-baseline justify-between gap-3 text-[13px]"><span class="min-w-0 truncate group-hover:underline">{{ $row['label'] }}</span><span class="num shrink-0"><b>{{ $row['text'] ?? number_format($row['value']) }}</b>@isset($row['note']) <span class="text-muted">{{ $row['note'] }}</span>@endisset</span></span>
                <span aria-hidden="true" class="block h-2 rounded-r-[4px] bg-sunken"><span class="block h-2 rounded-r-[4px] {{ $row['colour'] ?? $colour }}" style="width: {{ $row['value'] > 0 ? max(1, round(100 * $row['value'] / $max, 1)) : 0 }}%"></span></span>
            </a>
        </li>
    @endforeach
</ul>

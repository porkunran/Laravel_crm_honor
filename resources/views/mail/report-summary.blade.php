@use(App\Domain\Reports\Change)
@use(App\Domain\Reports\Numbers)
@use(App\Domain\Support\Money)
@use(App\Enums\Measure)
@php $isMonth = $yearCards !== null; @endphp
<x-mail.report :title="$kind->label()" :subtitle="$period->label().', compared with '.$before->label()" :$link>
    <x-mail.section title="Growth" :columns="$isMonth ? ['', 'Now', 'Month before', 'Last year'] : ['', 'Now', 'Week before']">
        @foreach ($cards as $index => $card)
            <tr><td style="padding:8px 0;border-bottom:1px solid #e5e7eb"><a href="{{ $card['url'] }}" style="color:#3a3ad6;font-weight:600;text-decoration:none">{{ $card['label'] }}</a></td>
                <td align="right" style="padding:8px 0 8px 8px;border-bottom:1px solid #e5e7eb;font-weight:700;white-space:nowrap">{{ $card['value'] }}</td>
                <td align="right" style="padding:8px 0 8px 8px;border-bottom:1px solid #e5e7eb"><x-mail.change :change="$card['change']" /></td>
                @if ($isMonth)<td align="right" style="padding:8px 0 8px 8px;border-bottom:1px solid #e5e7eb"><x-mail.change :change="$yearCards[$index]['change']" /></td>@endif</tr>
        @endforeach
    </x-mail.section>
    @foreach (['improved' => 'Improved', 'declined' => 'Declined', 'watch' => 'Watch'] as $key => $label)
        @if ($changes[$key])<h2 style="margin:26px 0 6px;font-size:16px">{{ $label }}</h2><ul style="margin:0;padding-left:20px;font-size:14px">@foreach ($changes[$key] as $line)<li>{{ $line }}</li>@endforeach</ul>@endif
    @endforeach
    @if ($isMonth)
        <x-mail.section title="Top 3 reasons we lost leads" :columns="['', 'Leads', 'Share', 'Month before']">
            @forelse ($reasons as $row)<x-mail.row :cells="[$row['name'], $row['count'], Numbers::percentText($row['percent']), $row['before']]" :url="route('reports.win-loss', ['period' => 'custom', 'from' => $period->from->toDateString(), 'to' => $period->to->toDateString()])" />@empty<tr><td colspan="4" style="padding:8px 0;color:#4b5563">No leads were lost</td></tr>@endforelse
        </x-mail.section>
        <x-mail.section title="How far the month's leads got" :columns="['', 'Leads', 'Share']">
            @foreach ($funnel as $step)<x-mail.row :cells="[$step['label'], $step['count'], Numbers::percentText($step['percent'])]" />@endforeach
        </x-mail.section>
        <x-mail.section title="By project" :columns="['', 'Leads', 'Visits', 'Bookings', 'Value']">
            @foreach ($projects as $row)<x-mail.row :cells="[$row['name'], $row['numbers']->get(Measure::Leads), $row['numbers']->get(Measure::VisitsDone), $row['numbers']->get(Measure::Bookings), $row['numbers']->get(Measure::BookingValue) ? Money::short($row['numbers']->get(Measure::BookingValue)) : '–']" />@endforeach
        </x-mail.section>
    @endif
    @foreach (['Best sources' => $best, 'Weakest sources' => $weakest] as $title => $rows)
        @if ($rows)
            <x-mail.section :$title :columns="['', 'Leads', 'Visits', 'Bookings']">
                @foreach ($rows as $row)
                    @php $change = Change::between($row['numbers']->get(Measure::Leads), $row['before']->get(Measure::Leads)); @endphp
                    <x-mail.row :cells="[$row['name'], $row['numbers']->get(Measure::Leads), $row['numbers']->get(Measure::VisitsDone), $row['numbers']->get(Measure::Bookings)]" :note="'Leads: '.(['up' => '▲ ', 'down' => '▼ '][$change->direction] ?? '').$change->text" />
                @endforeach
            </x-mail.section>
        @endif
    @endforeach
    <x-mail.section title="By executive" :columns="['', 'Leads', 'In time', 'Visits', 'Bookings']">
        @forelse ($people as $row)<x-mail.row :cells="[$row['name'], $row['numbers']->get(Measure::Leads), Numbers::percentText($row['numbers']->inTime()), $row['numbers']->get(Measure::VisitsDone), $row['numbers']->get(Measure::Bookings)]" />@empty<tr><td colspan="5" style="padding:8px 0;color:#4b5563">Nothing in this period</td></tr>@endforelse
    </x-mail.section>
</x-mail.report>

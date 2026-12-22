@props(['change'])
<span style="white-space:nowrap;font-size:13px;color:{{ $change->isGood === null ? '#4b5563' : ($change->isGood ? '#166534' : '#b91c1c') }}">{{ ['up' => '▲ ', 'down' => '▼ '][$change->direction] ?? '' }}{{ $change->text }}</span>

@props(['title', 'more' => 0, 'url' => null, 'columns' => []])
<h2 style="margin:26px 0 6px;font-size:16px">{{ $title }}</h2>
<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:14px">
@if ($columns)<tr>@foreach ($columns as $column)<th scope="col" align="{{ $loop->first ? 'left' : 'right' }}" style="padding:6px 0 6px {{ $loop->first ? 0 : 8 }}px;border-bottom:1px solid #d1d5db;font-size:12px;color:#4b5563">{{ $column }}</th>@endforeach</tr>@endif
{{ $slot }}
</table>
@if ($more > 0 && $url)<p style="margin:8px 0 0;font-size:14px"><a href="{{ $url }}" style="color:#3a3ad6">and {{ $more }} more</a></p>@endif

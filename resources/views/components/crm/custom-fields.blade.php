{{-- The custom fields of a lead or customer, as rows of a description list. --}}
@props(['answers'])
@foreach ($answers as $label => $value)<div><dt class="text-xs text-muted">{{ $label }}</dt><dd class="num break-words font-semibold">{{ $value ?? 'Not given' }}</dd></div>@endforeach

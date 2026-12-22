{{-- Desktop data table. Phones show the same rows as cards, written next to it by each screen. --}}
@props(['label', 'columns'])
<div {{ $attributes->class('relative overflow-x-auto rounded-card border border-line bg-surface shadow-card') }} role="region" aria-label="{{ $label }}" tabindex="0">
    <table class="w-full border-collapse text-left text-sm">
        <thead class="border-b border-line text-xs text-muted">
            <tr>@foreach ($columns as $column)<th scope="col" class="whitespace-nowrap px-4 py-3 font-medium">{!! $column === '' ? '<span class="sr-only">Actions</span>' : e($column) !!}</th>@endforeach</tr>
        </thead>
        <tbody class="divide-y divide-line [&_td]:px-4 [&_td]:py-3">{{ $slot }}</tbody>
    </table>
</div>

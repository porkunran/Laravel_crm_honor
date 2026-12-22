{{-- When a follow-up is due; red with how late it is once it has passed. --}}
@props(['followUp'])
@if ($followUp)
    <span {{ $attributes->class(['num whitespace-nowrap text-xs font-semibold', 'text-danger-ink' => $followUp->isOverdue()]) }}>{{ $followUp->isOverdue() ? 'Overdue '.$followUp->due_at->diffForHumans(syntax: true, short: true) : \App\Domain\Support\DateText::moment($followUp->due_at) }}</span>
@endif

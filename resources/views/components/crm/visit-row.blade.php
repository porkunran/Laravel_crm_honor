{{-- One visit in a day's list. --}}
@props(['visit', 'showDate' => false, 'showPerson' => false])
@php $canWork = $visit->isOpen(); @endphp
<li {{ $attributes->class('flex items-center gap-3 rounded-card border border-line bg-surface p-3 shadow-card') }}>
    <span class="num w-16 shrink-0 text-[13px] font-bold">{{ \App\Domain\Support\DateText::time($visit->scheduled_at) }}@if ($showDate)<span class="block text-[11px] font-normal text-muted">{{ $visit->scheduled_at->format('d/m') }}</span>@endif</span>
    <a href="{{ route('leads.show', $visit->lead_id) }}" class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold">{{ $visit->customer->name }}</span>
        <span class="num block truncate text-xs text-muted">{{ $visit->projectName() }} · {{ $visit->visitors }} {{ $visit->visitors === 1 ? 'person' : 'people' }}@if ($visit->pickup->value === 'cab') · pickup @endif @if ($showPerson) · {{ $visit->assignee->name ?? 'Nobody' }}@endif</span></a>
    @if ($canWork)<x-ui.button size="sm" :variant="$visit->needsFeedback() ? 'primary' : 'secondary'" :aria-label="($visit->needsFeedback() ? 'Give feedback: ' : 'Open visit: ').$visit->customer->name" x-on:click="$dispatch('open-visit', { lead: {{ $visit->lead_id }} })">{{ $visit->needsFeedback() ? 'Feedback' : 'Open' }}</x-ui.button>
    @else<x-ui.badge :colour="$visit->status->colour()">{{ $visit->status->label() }}</x-ui.badge>@endif
</li>

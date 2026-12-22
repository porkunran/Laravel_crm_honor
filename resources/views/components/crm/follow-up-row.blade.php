@props(['followUp', 'showDate' => false, 'showPerson' => false])
@php $late = $followUp->isOverdue(); $isDone = $followUp->status === \App\Enums\FollowUpStatus::Done; $time = $isDone ? $followUp->closed_at : $followUp->due_at; @endphp
<li {{ $attributes->class(['flex items-center gap-3 rounded-card border border-line bg-surface p-3 shadow-card', 'border-l-4 border-l-danger' => $late, 'border-l-4 border-l-brand' => ! $late && ! $isDone, 'border-l-4 border-l-success' => $isDone]) }}>
    <span class="w-16 shrink-0">
        <span @class(['num block text-[13px] font-bold', 'text-danger-ink' => $late])>{{ $late ? $time->diffForHumans(syntax: true, short: true).' late' : \App\Domain\Support\DateText::time($time) }}</span>
        <span class="block text-[11px] text-muted">{{ $showDate && ! $late ? $time->format('d/m') : $followUp->type->label() }}</span>
    </span>
    <a href="{{ route('leads.show', $followUp->lead_id) }}" class="min-w-0 flex-1">
        <span class="block truncate text-sm font-semibold">{{ $followUp->customer->name }}</span>
        <span class="block truncate text-xs text-muted">{{ $followUp->title }} · {{ $followUp->lead->projectName() }}@if ($showPerson) · {{ $followUp->assignee->name ?? 'Nobody' }}@endif</span>
    </a>
    @unless ($isDone)
        <span class="flex shrink-0 items-center">
            <x-ui.icon-button icon="calendar" :label="'Move follow-up with '.$followUp->customer->name" x-on:click="$dispatch('open-follow-up-move', { lead: {{ $followUp->lead_id }} })" class="max-sm:hidden" />
            <x-ui.icon-button icon="check" :label="'Mark done: '.$followUp->customer->name" x-on:click="$dispatch('{{ $followUp->type === \App\Enums\FollowUpType::Call ? 'open-log-call' : 'open-follow-up-done' }}', { lead: {{ $followUp->lead_id }} })" />
            <x-ui.icon-button icon="phone" :label="'Call '.$followUp->customer->name" href="tel:{{ $followUp->customer->primary_phone }}" x-on:click="$dispatch('open-log-call', { lead: {{ $followUp->lead_id }} })" class="bg-brand-soft text-brand-ink" />
        </span>
    @endunless
</li>

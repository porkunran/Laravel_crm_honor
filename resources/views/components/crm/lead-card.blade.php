{{-- A lead in a list: who, what they want, where it stands and when to act. --}}
@props(['lead', 'stale' => false, 'showOwner' => false])
<a href="{{ route('leads.show', $lead) }}" {{ $attributes->class('flex items-start gap-3 rounded-card border border-line bg-surface p-3.5 shadow-card hover:border-brand-line') }}>
    <x-ui.avatar :name="$lead->customer->name" />
    <span class="min-w-0 flex-1">
        <span class="flex justify-between gap-2"><span class="truncate text-[15px] font-semibold">{{ $lead->customer->name }}</span><span class="num shrink-0 text-[11px] text-muted">{{ $lead->code }}</span></span>
        <span class="mt-0.5 block text-[13px] text-muted">{{ $lead->projectName() }}@if ($need = $lead->requirement?->summary()) · {{ $need }}@endif</span>
        <span class="mt-2 flex flex-wrap items-center gap-1.5">
            <x-crm.lead-badges :$lead :$stale />
            <x-ui.badge class="max-w-full"><span class="truncate">{{ $lead->source->name }}@if ($lead->form_name) · {{ $lead->form_name }}@endif</span></x-ui.badge>
            @if ($showOwner)<x-ui.badge>{{ $lead->owner->name ?? 'No owner' }}</x-ui.badge>@endif
            <x-crm.due :follow-up="$lead->nextFollowUp" class="ml-auto" />
            @if (! $lead->isOpen() && $lead->closeReason())<span class="ml-auto text-xs text-muted">{{ $lead->closeReason() }}</span>@endif
        </span>
    </span>
</a>

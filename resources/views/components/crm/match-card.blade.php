{{-- One customer whose needs fit a project. The screen's component uses the WithMatches trait. --}}
@props(['match', 'showProject' => false])
@use(App\Enums\MatchStatus)
@php
    $customer = $match->customer;
    $last = $customer->leads->first();
    $isOpen = in_array($match->status, [MatchStatus::New, MatchStatus::Contacted], true);
    $canAct = $isOpen && ! $customer->do_not_contact_at && auth()->user()->can('update', $match);
@endphp
<li {{ $attributes->class('flex min-w-0 flex-col gap-3 rounded-card border border-line bg-surface p-4 shadow-card') }}>
    <div class="flex items-start gap-3">
        <x-crm.match-score :score="$match->score" />
        <div class="min-w-0 flex-1">
            <a href="{{ route('customers.show', $customer) }}" class="font-semibold hover:underline">{{ $customer->name }}</a>
            <p class="num text-[13px] text-muted">{{ $match->requirement->summary() ?: 'Requirement not complete' }}</p>
            @if ($showProject)<p class="text-[13px] font-semibold"><a href="{{ route('projects.show', ['project' => $match->project_id, 'tab' => 'matches']) }}" class="hover:underline">{{ $match->project->name }}</a></p>@endif
            @if ($last)<p class="text-xs text-muted">{{ $last->projectName() }}, {{ $last->created_at->format('M Y') }} · {{ $last->stage->label }}@if ($last->closeReason()): {{ $last->closeReason() }}@endif</p>@endif
            <p class="text-xs text-muted">With {{ $customer->owner->name ?? 'nobody yet' }}@if ($match->dismissReason) · {{ $match->dismissReason->label }}@endif @if ($match->contacted_at)· contacted {{ $match->contacted_at->format('d/m/Y') }}@endif</p>
            @if ($match->needsChecking())<p class="text-xs font-semibold text-warning-ink">No reply yet. Call them, or make a lead if they are interested.</p>@endif
        </div>
    </div>
    <x-crm.match-fit :$match />
    @if ($canAct)
        <div class="flex flex-wrap gap-2">
            @if ($match->status === MatchStatus::New)
                <x-ui.button size="sm" icon="whatsapp" wire:click="send({{ $match->id }}, 'whatsapp')" loading="send({{ $match->id }}, 'whatsapp')" loading-text="Sending…" :aria-label="'WhatsApp '.$customer->name">WhatsApp</x-ui.button>
                @if ($customer->email)<x-ui.button size="sm" variant="secondary" icon="mail" wire:click="send({{ $match->id }}, 'email')" loading="send({{ $match->id }}, 'email')" loading-text="Sending…" :aria-label="'Email '.$customer->name">Email</x-ui.button>@endif
            @endif
            <x-ui.button size="sm" variant="secondary" icon="phone" :href="'tel:'.$customer->primary_phone" :aria-label="'Call '.$customer->name">Call</x-ui.button>
            <x-ui.button size="sm" variant="secondary" icon="plus" wire:click="convert({{ $match->id }})" loading="convert({{ $match->id }})" :aria-label="'New lead for '.$customer->name">New lead</x-ui.button>
            <x-ui.button size="sm" variant="ghost" x-on:click="$dispatch('open-match-call', { match: {{ $match->id }} })" :aria-label="'Log call with '.$customer->name">Log call</x-ui.button>
            <x-ui.button size="sm" variant="ghost" wire:click="askReason({{ $match->id }})" :aria-label="'Dismiss '.$customer->name">Dismiss</x-ui.button>
        </div>
    @endif
</li>

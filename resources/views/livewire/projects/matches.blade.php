@use(App\Enums\MatchStatus)
@php $marks = ['yes' => ['✓', 'success', 'fits'], 'partly' => ['~', 'warning', 'partly fits'], 'no' => ['✗', 'danger', 'does not fit'], 'unknown' => ['?', 'neutral', 'not known']]; @endphp
<div class="flex flex-col gap-4">
    <dl class="grid grid-cols-4 overflow-hidden rounded-card border border-line bg-surface text-center shadow-card">
        @foreach (['matched' => 'Matched', 'contacted' => 'Contacted', 'converted' => 'New leads', 'booked' => 'Booked'] as $key => $label)
            <div class="flex flex-col-reverse border-r border-line px-1 py-3 last:border-r-0"><dt class="text-xs text-muted">{{ $label }}</dt><dd class="num text-xl font-bold">{{ $funnel[$key] }}</dd></div>
        @endforeach
    </dl>
    @if ($funnel['waiting'])<p class="num text-[13px] font-semibold text-warning-ink">{{ $funnel['waiting'] }} not contacted yet @if ($funnel['late'])· {{ $funnel['late'] }} waiting more than {{ \App\Queries\ProjectPage::MATCH_WAIT_DAYS }} days @endif</p>@endif
    <div class="flex flex-wrap gap-2" role="group" aria-label="Match status">
        @foreach (MatchStatus::cases() as $case)<x-ui.filter-chip :active="$status === $case->value" wire:click="choose('{{ $case->value }}')">{{ $case->label() }}</x-ui.filter-chip>@endforeach
    </div>

    @if ($matches->isEmpty())
        <x-ui.card as="div"><x-ui.empty-state title="No matches here" icon="search">Earlier customers whose budget, location and size fit this project will show here.</x-ui.empty-state></x-ui.card>
    @else
        <ul class="grid gap-3 lg:grid-cols-2">
            @foreach ($matches as $match)
                @php $customer = $match->customer; $last = $customer->leads->first(); $canAct = auth()->user()->can('update', $match); @endphp
                <li wire:key="match-{{ $match->id }}" class="flex min-w-0 flex-col gap-3 rounded-card border border-line bg-surface p-4 shadow-card">
                    <div class="flex items-start gap-3">
                        <span class="num flex size-12 shrink-0 items-center justify-center rounded-full border-4 border-brand bg-brand-soft text-base font-bold text-brand-ink" aria-label="Score {{ $match->score }} out of 100">{{ $match->score }}</span>
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('customers.show', $customer) }}" class="font-semibold hover:underline">{{ $customer->name }}</a>
                            <p class="num text-[13px] text-muted">{{ $match->requirement->summary() ?: 'Requirement not complete' }} · {{ $match->configuration->name() }}, {{ $match->configuration->priceLabel() }}</p>
                            @if ($last)<p class="text-xs text-muted">{{ $last->projectName() }}, {{ $last->created_at->format('M Y') }} · {{ $last->stage->label }}@if ($last->closeReason()): {{ $last->closeReason() }}@endif</p>@endif
                            <p class="text-xs text-muted">With {{ $customer->owner->name ?? 'nobody yet' }}@if ($match->dismissReason) · {{ $match->dismissReason->label }}@endif</p>
                        </div>
                    </div>
                    <ul class="flex flex-wrap gap-1.5">
                        @foreach (\App\Livewire\Projects\Matches::CRITERIA as $key => $label)
                            @php [$mark, $colour, $words] = $marks[$match->criteria[$key] ?? 'unknown'] ?? $marks['unknown']; @endphp
                            <li><x-ui.badge :$colour><span aria-hidden="true">{{ $mark }}</span>{{ $label }}<span class="sr-only"> {{ $words }}</span></x-ui.badge></li>
                        @endforeach
                    </ul>
                    @if ($canAct && in_array($match->status, [MatchStatus::New, MatchStatus::Contacted], true))
                        <div class="flex flex-wrap gap-2">
                            <x-ui.button size="sm" icon="phone" :href="'tel:'.$customer->primary_phone" :aria-label="'Call '.$customer->name">Call</x-ui.button>
                            @if ($match->status === MatchStatus::New)<x-ui.button size="sm" variant="secondary" wire:click="contacted({{ $match->id }})" loading="contacted({{ $match->id }})">Contacted</x-ui.button>@endif
                            <x-ui.button size="sm" variant="secondary" wire:click="convert({{ $match->id }})" loading="convert({{ $match->id }})">Make a lead</x-ui.button>
                            <x-ui.button size="sm" variant="ghost" wire:click="askReason({{ $match->id }})">Dismiss</x-ui.button>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
        {{ $matches->links() }}
    @endif

    <x-ui.slide-over title="Dismiss match" id="dismiss-match" wire:model="open">
        @if ($open)
            <x-crm.sheet-form :labels="['reason_id' => 'Reason']" :show="$showErrorSummary" save="Dismiss">
                <x-ui.select label="Reason" name="reason_id" required placeholder="Choose a reason" :options="$reasons" wire:model="reason_id" />
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>

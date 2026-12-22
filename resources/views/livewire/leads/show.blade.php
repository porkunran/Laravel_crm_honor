@use(App\Domain\Support\{DateText, PhoneNumber})
@php
    $customer = $lead->customer;
    $next = $lead->nextFollowUp;
    $act = 'flex min-h-14 flex-col items-center justify-center gap-1 rounded-control text-xs font-semibold';
    $menu = 'flex min-h-control w-full items-center gap-3 rounded-lg px-3 text-left text-sm hover:bg-sunken';
    $requirement = $lead->requirement;
    $facts = ['Project' => $lead->projectName(), 'Budget' => $requirement?->budgetLabel(), 'Need' => implode(' · ', array_filter([$requirement?->bhkLabel(), $requirement?->purpose?->label])), 'Timeline' => $requirement?->timeline?->label];
@endphp
<div class="flex flex-col gap-4">
    <header class="sticky top-0 z-20 -mx-4 -mt-3 flex flex-col gap-3 border-b border-line bg-surface px-4 pb-3.5 pt-2 sm:static sm:mx-0 sm:mt-0 sm:rounded-card sm:border sm:p-5 sm:shadow-card">
        <div class="flex items-center gap-2">
            <x-ui.icon-button icon="chevron-left" label="Back to leads" :href="route('leads.index')" class="-ml-2.5" />
            <span class="num text-xs text-muted">{{ $lead->code }} · {{ $lead->source->name }} · {{ $lead->created_at->diffForHumans(syntax: true) }} old</span>
            @if ($canWork && $lead->isOpen())
                <div x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false" class="relative ml-auto">
                    <x-ui.icon-button icon="more" label="More actions" x-on:click="open = ! open" x-bind:aria-expanded="open" class="-mr-2.5" />
                    <div x-show="open" x-cloak x-transition.opacity x-on:click="open = false" class="absolute right-0 z-30 w-60 rounded-control border border-line bg-surface p-1.5 shadow-pop">
                        <button type="button" class="{{ $menu }}" x-on:click="$dispatch('open-stage', { lead: {{ $lead->id }} })"><x-ui.icon name="chevron-right" />Change stage</button>
                        <button type="button" class="{{ $menu }}" x-on:click="$dispatch('open-extras', { lead: {{ $lead->id }}, mode: 'note' })"><x-ui.icon name="edit" />Add a note</button>
                        <button type="button" class="{{ $menu }}" x-on:click="$dispatch('open-visit', { lead: {{ $lead->id }} })"><x-ui.icon name="flag" />{{ $lead->nextVisit ? 'Open site visit' : 'Plan a site visit' }}</button>
                        @unless ($lead->channelPartner || $lead->pendingClaim)<button type="button" class="{{ $menu }}" x-on:click="$dispatch('open-extras', { lead: {{ $lead->id }}, mode: 'broker' })"><x-ui.icon name="briefcase" />Add a broker</button>@endunless
                        @if ($lead->project_unknown && ! $lead->project_id)<button type="button" class="{{ $menu }}" x-on:click="$dispatch('open-extras', { lead: {{ $lead->id }}, mode: 'first_project' })"><x-ui.icon name="building" />Choose the project</button>@endif
                        <button type="button" class="{{ $menu }}" x-on:click="$dispatch('open-extras', { lead: {{ $lead->id }}, mode: 'project' })"><x-ui.icon name="building" />Add to another project</button>
                        <button type="button" class="{{ $menu }}" wire:click="togglePriority"><x-ui.icon name="star" />{{ $lead->is_high_priority ? 'Remove high priority' : 'Mark high priority' }}</button>
                        @if ($canAssign)<button type="button" class="{{ $menu }}" x-on:click="$dispatch('open-extras', { lead: {{ $lead->id }}, mode: 'owner' })"><x-ui.icon name="users" />Change owner</button>@endif
                        <button type="button" class="{{ $menu }}" x-on:click="$dispatch('open-stage', { lead: {{ $lead->id }}, close: true })"><x-ui.icon name="x" />Close lead</button>
                    </div>
                </div>
            @endif
        </div>
        <div class="flex items-center gap-3">
            <x-ui.avatar :name="$customer->name" class="size-12 text-lg" />
            <div class="min-w-0 flex-1">
                <h1 class="truncate text-xl font-bold"><a href="{{ route('customers.show', $customer) }}" class="hover:underline">{{ $customer->name }}</a></h1>
                <p class="num truncate text-[13px] text-muted">{{ PhoneNumber::display($customer->primary_phone) }}@if ($customer->email) · {{ $customer->email }}@endif</p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-1.5">
            <x-crm.lead-badges :$lead :stale="$isStale" />
            <span class="ml-auto text-xs text-muted">Owner: {{ $lead->owner->name ?? 'nobody yet' }}</span>
        </div>
        @if ($canWork && $lead->isOpen())
            <div class="grid grid-cols-4 gap-2">
                <a href="tel:{{ $customer->primary_phone }}" x-on:click="$dispatch('open-log-call', { lead: {{ $lead->id }} })" class="{{ $act }} bg-brand text-on-brand hover:bg-brand-hover"><x-ui.icon name="phone" />Call</a>
                <button type="button" x-on:click="$dispatch('open-message', { lead: {{ $lead->id }}, channel: 'whatsapp' })" class="{{ $act }} border border-success-line bg-success-soft text-success-ink"><x-ui.icon name="whatsapp" />WhatsApp</button>
                <button type="button" x-on:click="$dispatch('open-message', { lead: {{ $lead->id }}, channel: 'email' })" class="{{ $act }} border border-line bg-surface hover:bg-sunken"><x-ui.icon name="mail" />Email</button>
                <button type="button" x-on:click="$dispatch('open-log-call', { lead: {{ $lead->id }} })" class="{{ $act }} border border-line bg-surface hover:bg-sunken"><x-ui.icon name="plus" />Log</button>
            </div>
        @endif
    </header>

    <div class="grid items-start gap-4 lg:grid-cols-[22rem_minmax(0,1fr)]">
        <div class="flex min-w-0 flex-col gap-4">
            @if (! $canWork)<x-ui.banner>You can read this history. Only {{ $lead->owner->name ?? 'a manager' }} can work on this lead.</x-ui.banner>@endif

            @if ($lead->isOpen() && $next)
                @php $late = $next->isOverdue(); @endphp
                <section aria-labelledby="next-action" @class(['flex items-center gap-3 rounded-card border p-3.5', 'border-danger-line bg-danger-soft text-danger-ink' => $late, 'border-warning-line bg-warning-soft text-warning-ink' => ! $late])>
                    <div class="min-w-0 flex-1">
                        <h2 id="next-action" class="text-xs font-semibold uppercase tracking-wide">{{ $late ? 'Overdue' : 'Next action' }}</h2>
                        <p class="mt-1 text-[15px] font-semibold text-ink">{{ $next->title }}</p>
                        <p class="num mt-0.5 text-[13px]">{{ DateText::moment($next->due_at) }} · {{ DateText::relative($next->due_at) }}</p>
                        @if ($next->assigned_to !== $lead->owner_id)<p class="mt-0.5 text-[13px]">With {{ $next->assignee->name ?? 'nobody' }}</p>@endif
                    </div>
                    @if ($canWork)
                        <div class="flex flex-col gap-1.5">
                            <x-ui.button size="sm" x-on:click="$dispatch('{{ $next->type->doneEvent() }}', { lead: {{ $lead->id }} })">Done</x-ui.button>
                            <x-ui.button size="sm" variant="secondary" x-on:click="$dispatch('open-follow-up-move', { lead: {{ $lead->id }} })">Move</x-ui.button>
                        </div>
                    @endif
                </section>
            @elseif (! $lead->isOpen())
                <section @class(['flex flex-col gap-2 rounded-card border p-3.5', 'border-success-line bg-success-soft text-success-ink' => $lead->booking, 'border-line bg-surface' => ! $lead->booking])>
                    <h2 class="text-[15px] font-semibold">{{ $lead->stage->label }}@if ($lead->closeReason()): {{ $lead->closeReason() }}@endif</h2>
                    @if ($lead->booking)<p class="num text-[13px]">{{ $lead->booking->project->name }}, {{ $lead->booking->unit_label }} · {{ \App\Domain\Support\Money::short($lead->booking->agreement_value) }} · {{ $lead->booking->booked_on->format('d/m/Y') }}</p>
                        @if ($canOpenBooking)<x-ui.button size="sm" variant="secondary" class="self-start" :href="route('bookings.show', $lead->booking)">Open booking {{ $lead->booking->code }}</x-ui.button>@endif
                    @endif
                    <p class="num text-[13px]">Closed {{ $lead->closed_at->format('d/m/Y') }}</p>
                    <x-ui.button size="sm" variant="secondary" class="self-start" :href="route('leads.create', ['customer' => $customer->id])">New enquiry for {{ $customer->name }}</x-ui.button>
                </section>
            @endif

            @if ($lead->pendingClaim)
                <x-ui.banner type="warning"><b>{{ $lead->pendingClaim->partner->label() }} says they brought this customer.</b> {{ $canAssign ? 'We already had this lead, so decide who gets the credit.' : 'A manager will decide.' }}
                    @if ($canAssign)<span class="mt-2 flex gap-2"><x-ui.button size="sm" wire:click="decideClaim(true)">Accept</x-ui.button><x-ui.button size="sm" variant="secondary" wire:click="decideClaim(false)">Refuse</x-ui.button></span>@endif</x-ui.banner>
            @endif
            @foreach ($lead->blockedUnits as $unit)
                <x-ui.banner wire:key="held-{{ $unit->id }}" type="info" icon="lock">Unit <b>{{ $unit->number }}</b> is blocked for them until {{ DateText::moment($unit->blocked_until) }}
                    @if ($canWork)<x-slot:action><x-ui.button size="sm" x-on:click="$dispatch('open-stage', { lead: {{ $lead->id }}, stage: {{ $wonStage }}, unit: {{ $unit->id }} })">Book</x-ui.button></x-slot:action> @endif</x-ui.banner>
            @endforeach

            @if ($previous = $lead->previousLead)
                <a href="{{ route('leads.show', $previous) }}" class="flex items-center gap-3 rounded-card border border-violet-line bg-violet-soft px-3.5 py-3 text-[13px] text-violet-ink">
                    <x-ui.icon name="history" />
                    <span class="flex-1"><span class="font-bold">Returning customer</span><br>Earlier lead {{ $previous->code }} · {{ $previous->projectName() }} · {{ $previous->stage->label }}@if ($previous->closed_at) in {{ $previous->closed_at->format('M') }}@endif{{ $previous->closeReason() ? ': '.$previous->closeReason() : '' }}</span>
                    <span class="font-semibold">Open</span>
                </a>
            @endif

            <dl class="grid grid-cols-2 gap-3 rounded-card border border-line bg-surface p-3.5 text-[13px] shadow-card">
                @foreach ($facts as $label => $value)<div><dt class="text-xs text-muted">{{ $label }}</dt><dd class="font-semibold">{{ $value ?: 'Not known' }}</dd></div>@endforeach
            </dl>
        </div>

        <div class="flex min-w-0 flex-col gap-4 lg:rounded-card lg:border lg:border-line lg:bg-surface lg:p-5 lg:shadow-card">
            <div role="group" aria-label="Lead sections" class="flex gap-5 border-b border-line text-sm">
                @foreach (['activity' => 'Activity', 'details' => 'Details', 'requirement' => 'Requirement'] as $key => $label)
                    <button type="button" wire:click="$set('tab', '{{ $key }}')" aria-pressed="{{ $tab === $key ? 'true' : 'false' }}" class="-mb-px min-h-control border-b-2 border-transparent text-muted aria-pressed:border-brand aria-pressed:font-semibold aria-pressed:text-ink">{{ $label }}</button>
                @endforeach
            </div>

            @if ($tab === 'details')
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    @foreach (['Mobile' => PhoneNumber::display($customer->primary_phone), 'Email' => $customer->email, 'Source' => implode(' · ', array_filter([$lead->source->name, $lead->form_name])), 'Broker' => $lead->channelPartner?->label() ?? 'None', 'Received' => $lead->created_at->format('d/m/Y, g:i a'), 'First contacted' => $lead->first_contacted_at?->format('d/m/Y, g:i a'), 'Location of project' => $lead->project?->locality?->name] as $label => $value)
                        <div><dt class="text-xs text-muted">{{ $label }}</dt><dd class="num break-words font-semibold">{{ $value ?: 'Not known' }}</dd></div>
                    @endforeach
                    <x-crm.custom-fields :$answers />
                    @if ($lead->message)<div class="sm:col-span-2"><dt class="text-xs text-muted">Original message</dt><dd class="whitespace-pre-line">{{ $lead->message }}</dd></div>@endif
                </dl>
                <div class="flex flex-wrap gap-2">
                    @if ($canWork && $canEditCustomer && $answers)<x-ui.button size="sm" variant="secondary" icon="edit" x-on:click="$dispatch('open-custom-fields', { entity: 'lead', id: {{ $lead->id }} })">Edit more details</x-ui.button>@endif
                    @if ($canWork && $canEditCustomer)<x-ui.button size="sm" variant="secondary" icon="edit" x-on:click="$dispatch('open-customer-edit', { customer: {{ $customer->id }} })">Edit contact details</x-ui.button>@endif
                    <x-ui.button size="sm" variant="secondary" :href="route('customers.show', $customer)">Customer profile · {{ $customer->leads->count() }} {{ $customer->leads->count() === 1 ? 'lead' : 'leads' }}</x-ui.button>
                </div>
            @elseif ($tab === 'requirement')
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    @foreach (['Bedrooms' => $requirement?->bhkLabel(), 'Budget' => $requirement?->budgetLabel(), 'Preferred locations' => $requirement?->localities->pluck('name')->implode(', '), 'Area' => $requirement?->areaLabel(), 'Highest rate' => $requirement?->rate_max ? '₹'.number_format((float) $requirement->rate_max).' per sq ft' : null, 'Purpose' => $requirement?->purpose?->label, 'Timeline' => $requirement?->timeline?->label, 'Notes' => $requirement?->notes] as $label => $value)
                        <div><dt class="text-xs text-muted">{{ $label }}</dt><dd class="num whitespace-pre-line font-semibold">{{ $value ?: 'Not given' }}</dd></div>
                    @endforeach
                </dl>
                @if ($requirement?->fulfilled_by_booking_id)<p class="text-sm text-muted">Met by a booking, so it is no longer matched to projects.</p>
                @elseif ($requirement && ! $requirement->is_active)<p class="text-sm text-muted">They bought, so it is no longer matched to projects.</p>@endif
                @if ($canWork && $lead->isOpen())<x-ui.button size="sm" variant="secondary" icon="edit" class="self-start" x-on:click="$dispatch('open-requirement', { lead: {{ $lead->id }} })">Edit requirement</x-ui.button>@endif
            @else
                <livewire:leads.timeline :customer-id="$customer->id" :lead-id="$lead->id" wire:key="timeline-{{ $lead->id }}" />
            @endif
        </div>
    </div>

    @if ($canWork)
        <x-crm.sheets />
        <livewire:leads.message-sheet />
        <livewire:leads.extras-sheet />
        <livewire:leads.requirement-sheet />
        <livewire:customers.edit-sheet />
        @if ($answers)<livewire:custom-fields.sheet />@endif
    @endif
</div>

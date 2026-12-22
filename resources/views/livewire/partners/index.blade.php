@use(App\Domain\Support\{Money, PhoneNumber})
@use(App\Enums\CommissionStatus)
<div class="flex flex-col gap-4">
    <x-layout.page-header title="Brokers" description="Channel partners, the customers they bring and what we owe them">
        <x-ui.button icon="plus" x-on:click="$dispatch('open-partner', { step: 'broker' })">Add broker</x-ui.button>
    </x-layout.page-header>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-ui.kpi-card label="Broker leads" :value="$totals['leads']" :delta="$totals['share'].'% of all leads'" :href="route('partners')" />
        <x-ui.kpi-card label="Broker bookings" :value="$totals['bookings']" :href="route('partners', ['tab' => 'commissions'])" />
        <x-ui.kpi-card label="Commission due" :value="Money::short($totals['due'])" :delta="$totals['pending'] ? $totals['pending'].' waiting for approval' : null" :href="route('partners', ['tab' => 'commissions'])" />
        <x-ui.kpi-card label="Paid this year" :value="Money::short($totals['paid'])" :href="route('partners', ['tab' => 'commissions', 'status' => 'paid'])" />
    </div>

    @if ($claims->isNotEmpty())
        <x-ui.card title="Claims to decide">
            <p class="mb-2 text-xs text-muted">These customers already had an open lead without a broker when the broker claimed them.</p>
            <ul class="divide-y divide-line">
                @foreach ($claims as $claim)
                    <li wire:key="claim-{{ $claim->id }}" class="flex flex-wrap items-center gap-3 py-3 text-sm first:pt-0 last:pb-0"><span class="min-w-0 flex-1"><b>{{ $claim->partner->label() }}</b> claims <a class="font-semibold text-brand-ink underline underline-offset-2" href="{{ route('leads.show', $claim->lead_id) }}">{{ $claim->lead->customer->name }}</a><span class="num block text-xs text-muted">{{ $claim->lead->projectName() }} · lead since {{ $claim->lead->created_at->format('d/m/Y') }} · claimed {{ $claim->created_at->format('d/m/Y') }}</span></span>
                        <span class="flex gap-2"><x-ui.button size="sm" variant="secondary" :aria-label="'Refuse '.$claim->partner->name" wire:click="decide({{ $claim->id }}, false)">Refuse</x-ui.button><x-ui.button size="sm" :aria-label="'Accept '.$claim->partner->name" wire:click="decide({{ $claim->id }}, true)">Accept</x-ui.button></span></li>
                @endforeach
            </ul>
        </x-ui.card>
    @endif

    <x-ui.segments label="Section" name="tab" class="self-start" :options="\App\Livewire\Partners\Index::TABS" wire:model.live="tab" />

    @if ($showsBrokers)
        <label class="relative block"><span class="sr-only">Search brokers</span><x-ui.icon name="search" class="pointer-events-none absolute inset-y-0 left-3.5 my-auto size-4.5 text-muted" />
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Name, firm or mobile" autocomplete="off" class="control pl-11"></label>
        @if ($partners->isEmpty())
            <x-ui.card as="div"><x-ui.empty-state :title="$search === '' ? 'No brokers yet' : 'No brokers match'" icon="briefcase">{{ $search === '' ? 'Add a broker, then choose them on the leads they bring.' : 'Try another spelling.' }}</x-ui.empty-state></x-ui.card>
        @else
            <ul class="grid gap-3 lg:grid-cols-2">
                @foreach ($partners as $partner)
                    <li wire:key="partner-{{ $partner->id }}" class="flex min-w-0 flex-col gap-3 rounded-card border border-line bg-surface p-4 shadow-card">
                        <div class="flex items-start gap-3"><x-ui.avatar :name="$partner->name" /><div class="min-w-0 flex-1"><h2 class="truncate font-semibold">{{ $partner->name }}</h2><p class="num break-words text-[13px] text-muted">{{ implode(' · ', array_filter([$partner->firm, PhoneNumber::display($partner->phone), $partner->rera_number ? 'RERA '.$partner->rera_number : null])) }}</p></div><x-ui.badge :colour="$partner->is_active ? 'success' : 'neutral'">{{ $partner->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></div>
                        <dl class="grid grid-cols-4 gap-2 text-center">@foreach (['Open leads' => $partner->open_leads_count, 'Visits' => $partner->visits_count, 'Booked' => $partner->bookings_count, 'Due' => Money::short((int) $partner->due_sum)] as $label => $value)<div class="flex flex-col-reverse"><dt class="text-xs text-muted">{{ $label }}</dt><dd class="num font-bold">{{ $value }}</dd></div>@endforeach</dl>
                        <div class="flex gap-2"><x-ui.button size="sm" variant="secondary" :aria-label="'Edit '.$partner->name" x-on:click="$dispatch('open-partner', { step: 'broker', id: {{ $partner->id }} })">Edit</x-ui.button><x-ui.button size="sm" variant="secondary" :aria-label="'Commission rates of '.$partner->name" x-on:click="$dispatch('open-partner', { step: 'rates', id: {{ $partner->id }} })">Rates</x-ui.button></div>
                    </li>
                @endforeach
            </ul>
            {{ $partners->links() }}
        @endif
        <p class="text-xs text-muted">A broker has credit for a customer until that lead closes. A second broker is refused while the first has credit.</p>
    @else
        <div class="flex flex-wrap gap-2"><x-ui.filter-chip :active="$status === ''" wire:click="choose('')">All</x-ui.filter-chip>@foreach (CommissionStatus::cases() as $case)<x-ui.filter-chip :active="$status === $case->value" wire:click="choose('{{ $case->value }}')">{{ $case->label() }}</x-ui.filter-chip>@endforeach</div>
        @if ($commissions->isEmpty())
            <x-ui.card as="div"><x-ui.empty-state title="No commissions here" icon="briefcase">A commission is added by itself when a broker's customer books.</x-ui.empty-state></x-ui.card>
        @else
            <ul class="flex flex-col gap-3">
                @foreach ($commissions as $commission)
                    <li wire:key="commission-{{ $commission->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-card border border-line bg-surface p-4 shadow-card">
                        <div class="min-w-0 flex-1 basis-60"><p class="font-semibold">{{ $commission->partner->label() }}</p><p class="num text-[13px] text-muted"><a class="underline underline-offset-2" href="{{ route('bookings.show', $commission->booking_id) }}">{{ $commission->booking->customer->name }}</a> · {{ $commission->project->name }}, {{ $commission->booking->unit_label }}</p>
                            <p class="num text-xs text-muted">{{ $commission->commission_type ? $commission->commission_type->describe((float) $commission->commission_value) : 'No rate was set for this project' }}@if ($commission->paid_on) · paid {{ $commission->paid_on->format('d/m/Y') }}, {{ $commission->payment_reference }}@endif @if ($commission->reversed_at && $commission->paid_on)<b class="text-danger-ink">· to be taken back</b>@endif</p></div>
                        <span class="num text-lg font-bold">{{ Money::full($commission->amount) }}</span><x-ui.badge :colour="$commission->status->colour()">{{ $commission->status->label() }}</x-ui.badge>
                        @can('update', $commission)
                            @if ($commission->status === CommissionStatus::Pending)<x-ui.button size="sm" :aria-label="'Approve commission of '.$commission->partner->name" x-on:click="$dispatch('open-partner', { step: 'approve', id: {{ $commission->id }} })">Approve</x-ui.button>
                            @elseif ($commission->status === CommissionStatus::Approved)<x-ui.button size="sm" :aria-label="'Record payment to '.$commission->partner->name" x-on:click="$dispatch('open-partner', { step: 'pay', id: {{ $commission->id }} })">Record payment</x-ui.button>@endif
                        @endcan
                    </li>
                @endforeach
            </ul>
            {{ $commissions->links() }}
        @endif
    @endif
    <livewire:partners.partner-sheet />
</div>

@use(App\Domain\Bookings\BookingLedger)
@use(App\Domain\Support\Money)
<div class="flex flex-col gap-4">
    <x-layout.page-header title="Bookings" description="To add one, open the unit or the lead and record the booking" />
    <div class="flex flex-wrap gap-2">
        <label class="relative block min-w-56 flex-1"><span class="sr-only">Search bookings</span><x-ui.icon name="search" class="pointer-events-none absolute inset-y-0 left-3.5 my-auto size-4.5 text-muted" />
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Name, mobile, unit or booking number" autocomplete="off" class="control pl-11"></label>
        @if (count($projects) > 1)<label class="max-sm:w-full sm:w-56"><span class="sr-only">Project</span><select wire:model.live="project" class="control"><option value="">All projects</option>@foreach ($projects as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>@endif
    </div>
    <div class="-mx-4 flex gap-2 overflow-x-auto px-4 py-0.5 sm:mx-0 sm:flex-wrap sm:px-0">
        @foreach (\App\Queries\BookingListQuery::CHIPS as $chip => $label)<x-ui.filter-chip wire:key="chip-{{ $chip }}" :active="$show === $chip" :count="$counts[$chip]" :danger="$chip === 'overdue' && $counts[$chip] > 0" wire:click="choose('{{ $chip }}')">{{ $label }}</x-ui.filter-chip>@endforeach
    </div>
    @if ($bookings->isEmpty())
        <x-ui.card as="div">@if ($search !== '' || $project !== '')<x-ui.empty-state title="No bookings match" icon="search">Try another spelling, project or chip.</x-ui.empty-state>@else<x-ui.empty-state title="Nothing here" icon="rupee">Bookings show here when a lead is marked Won.</x-ui.empty-state>@endif</x-ui.card>
    @else
        <ul class="flex flex-col gap-3">
            @foreach ($bookings as $booking)
                @php $ledger = BookingLedger::for($booking); $missing = $documents->missing($booking)->count(); @endphp
                <li wire:key="booking-{{ $booking->id }}">
                    <a href="{{ route('bookings.show', $booking) }}" class="grid gap-x-6 gap-y-2 rounded-card border border-line bg-surface p-4 shadow-card hover:border-brand-line md:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_minmax(0,1fr)] md:items-center">
                        <span class="min-w-0"><span class="flex items-center gap-2"><span class="truncate font-semibold">{{ $booking->customer->name }}</span><x-ui.badge :colour="$booking->statusColour()">{{ $booking->statusLabel() }}</x-ui.badge></span>
                            <span class="num block truncate text-[13px] text-muted">{{ $booking->project->name }}, {{ $booking->unit_label }} · {{ $booking->code }} · {{ $booking->booked_on->format('d/m/Y') }}</span></span>
                        <span class="min-w-0"><span class="num flex justify-between text-[13px]"><span>{{ Money::short($ledger->received) }} received</span><span class="text-muted">of {{ Money::short($booking->agreement_value) }}</span></span>
                            <span aria-hidden="true" class="mt-1.5 block h-2 overflow-hidden rounded-full bg-sunken"><span class="block h-full rounded-full bg-success" style="width: {{ $booking->agreement_value ? min(100, round(100 * $ledger->received / $booking->agreement_value)) : 0 }}%"></span></span></span>
                        <span class="num flex flex-wrap gap-1.5 md:justify-end">
                            @if ($ledger->overdue)<x-ui.badge colour="danger">{{ Money::short($ledger->overdue) }} overdue</x-ui.badge>@endif
                            @if ($missing)<x-ui.badge colour="warning">{{ $missing }} {{ $missing === 1 ? 'document' : 'documents' }} missing</x-ui.badge>@endif
                            @if (! $booking->isActive() && $booking->refund_amount && ! $booking->refunded_on)<x-ui.badge colour="warning">Refund {{ Money::short($booking->refund_amount) }} to pay</x-ui.badge>@endif
                            <span class="text-xs text-muted">{{ $booking->lead->owner->name ?? 'No owner' }}</span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
        {{ $bookings->links() }}
    @endif
</div>

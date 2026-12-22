@use(App\Domain\Support\{Money, PhoneNumber})
@php
    $open = fn (string $step, ?int $payment = null) => "\$dispatch('open-booking-step', { booking: {$booking->id}, step: '{$step}'".($payment ? ", payment: {$payment}" : '').' })';
    $loan = $booking->loan;
    $percent = $booking->agreement_value ? min(100, (int) round(100 * $ledger->received / $booking->agreement_value)) : 0;
    $steps = [
        ['Booking amount', $ledger->received > 0, $booking->booked_on->format('d/m/Y'), null, null],
        ['Agreement', (bool) $booking->agreement_on, $booking->agreement_on?->format('d/m/Y'), 'agreement', $booking->agreement_on ? 'Change' : 'Record'],
        ['Home loan', $loan?->status === \App\Enums\LoanStatus::Disbursed, $loan ? $loan->status->label().', '.$loan->bank : 'Not entered', 'loan', $loan ? 'Update' : 'Add'],
        ['Payments', $ledger->balance === 0, $percent.'% received', null, null],
        ['Registration', (bool) $booking->registered_on, $booking->registered_on ? $booking->registered_on->format('d/m/Y').', '.$booking->registration_office.', '.$booking->registration_number : null, 'registration', $booking->registered_on ? 'Change' : 'Record'],
        ['Handover', (bool) $booking->handed_over_on, $booking->handed_over_on?->format('d/m/Y'), 'handover', $booking->handed_over_on ? 'Change' : 'Record'],
    ];
    $states = ['paid' => ['Paid', 'success'], 'overdue' => ['Overdue', 'danger'], 'upcoming' => ['Upcoming', 'warning'], 'later' => ['Later', 'neutral']];
@endphp
<div class="flex flex-col gap-4">
    <header class="flex flex-col gap-3 rounded-card border border-line bg-surface p-4 shadow-card sm:p-5">
        <div class="flex items-center gap-2"><x-ui.icon-button icon="chevron-left" label="Back to bookings" :href="route('bookings.index')" class="-ml-2.5" />
            <span class="num text-xs text-muted">{{ $booking->code }} · booked {{ $booking->booked_on->format('d/m/Y') }}</span><x-ui.badge :colour="$booking->statusColour()" class="ml-auto">{{ $booking->statusLabel() }}</x-ui.badge></div>
        <div><h1 class="text-xl font-bold">{{ $booking->customer->name }}</h1>
            <p class="num text-sm text-muted">{{ $booking->project->name }}, unit {{ $booking->unit_label }}@if ($booking->unit) · {{ $booking->unit->configuration->name() }}, {{ number_format($booking->unit->saleable_sqft) }} sq ft @endif · {{ PhoneNumber::display($booking->customer->primary_phone) }}</p></div>
        <div class="flex flex-wrap gap-2">
            @if ($mayEdit)<x-ui.button icon="rupee" x-on:click="{{ $open('payment') }}">Record payment</x-ui.button>@endif
            @can('view', $booking->lead)<x-ui.button variant="secondary" :href="route('leads.show', $booking->lead_id)">Open lead</x-ui.button>@endcan
            @if ($mayCancel && $booking->isActive() && ! $booking->registered_on)<x-ui.button variant="ghost" class="text-danger-ink" x-on:click="{{ $open('cancel') }}">Cancel booking</x-ui.button>@endif
        </div>
    </header>

    @unless ($booking->isActive())
        <x-ui.banner type="danger"><b>Cancelled on {{ $booking->cancelled_at->format('d/m/Y') }}:</b> {{ $booking->cancel_reason }}<br><span class="num">{{ $booking->refund_amount ? 'Refund '.Money::full($booking->refund_amount).($booking->refunded_on ? ', paid '.$booking->refunded_on->format('d/m/Y') : ', not paid yet') : 'No refund' }}</span>
            @if ($mayCancel && $booking->refund_amount && ! $booking->refunded_on)<x-slot:action><x-ui.button size="sm" variant="secondary" x-on:click="{{ $open('refund') }}">Refund paid</x-ui.button></x-slot:action> @endif</x-ui.banner>
    @endunless

    <section aria-label="Money" class="rounded-card border border-line bg-surface p-4 shadow-card sm:p-5">
        <dl class="grid grid-cols-3 gap-3">
            @foreach (['Agreement' => [$booking->agreement_value, ''], 'Received' => [$ledger->received, 'text-success-ink'], 'Overdue' => [$ledger->overdue, $ledger->overdue ? 'text-danger-ink' : '']] as $label => [$amount, $colour])
                <div><dt class="text-xs text-muted">{{ $label }}</dt><dd class="num text-lg font-bold sm:text-2xl {{ $colour }}">{{ Money::short($amount) }}</dd></div>
            @endforeach
        </dl>
        <div role="progressbar" aria-label="Received" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" class="mt-3 h-2.5 overflow-hidden rounded-full bg-sunken"><div class="h-full rounded-full bg-success" style="width: {{ $percent }}%"></div></div>
    </section>

    <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="flex min-w-0 flex-col gap-4">
            <x-ui.card title="Payment schedule">
                <x-slot:actions>@if ($mayEdit)<x-ui.button size="sm" variant="secondary" aria-label="Edit payment schedule" x-on:click="{{ $open('plan') }}">Edit</x-ui.button>@endif</x-slot:actions>
                <ul class="divide-y divide-line">
                    @forelse ($ledger->lines as $line)
                        @php [$state, $colour] = $states[$line['status']]; $milestone = $line['milestone']; @endphp
                        <li wire:key="milestone-{{ $milestone->id }}" class="num flex items-center gap-3 py-2.5 text-sm first:pt-0 last:pb-0"><span class="min-w-0 flex-1"><span class="block font-semibold">{{ $milestone->title }}</span><span class="block text-xs text-muted">{{ $milestone->due_on ? 'Due '.$milestone->due_on->format('d/m/Y') : 'Date set later' }}@if ($line['paid'] && $line['status'] !== 'paid') · {{ Money::full($line['paid']) }} received @endif</span></span>
                            <span class="text-right font-semibold">{{ Money::full($milestone->amount) }}<span class="block"><x-ui.badge :$colour>{{ $state }}</x-ui.badge></span></span></li>
                    @empty<li class="text-sm text-muted">No payment plan.</li>@endforelse
                </ul>
            </x-ui.card>
            <x-ui.card title="Payments received">
                <ul class="divide-y divide-line">
                    @forelse ($booking->payments as $payment)
                        <li wire:key="payment-{{ $payment->id }}" class="num flex items-center gap-3 py-2 text-sm first:pt-0 last:pb-0"><span class="min-w-0 flex-1"><b>{{ Money::full($payment->amount) }}</b><span class="block text-xs text-muted">{{ implode(' · ', array_filter([$payment->paid_on->format('d/m/Y'), $payment->mode?->label, $payment->reference, $payment->recorder ? 'by '.$payment->recorder->name : null])) }}</span></span>
                            @if ($mayCancel && $booking->isActive())<x-ui.icon-button icon="x" :label="'Remove payment of '.Money::full($payment->amount)" x-on:click="{{ $open('void', $payment->id) }}" />@endif</li>
                    @empty<li class="text-sm text-muted">Nothing received yet.</li>@endforelse
                </ul>
            </x-ui.card>
            <x-ui.card title="Documents">
                <x-slot:actions>@if ($mayEdit && $mayOpenDocuments)<x-ui.button size="sm" variant="secondary" icon="plus" x-on:click="{{ $open('document') }}">Add document</x-ui.button>@endif</x-slot:actions>
                <ul class="divide-y divide-line text-sm">
                    @foreach ($missing as $type)<li wire:key="missing-{{ $type->id }}" class="flex min-h-control items-center justify-between gap-3"><span>{{ $type->label }}</span><x-ui.badge colour="warning">Missing</x-ui.badge></li>@endforeach
                    @foreach ($booking->documents as $document)
                        <li wire:key="document-{{ $document->id }}" class="flex min-h-control items-center gap-3"><span class="min-w-0 flex-1">{{ $document->type->label }}@if ($mayOpenDocuments)<span class="block truncate text-xs text-muted">{{ $document->original_name }} · {{ $document->created_at->format('d/m/Y') }}</span>@endif</span>
                            @if ($mayOpenDocuments)<x-ui.icon-button icon="download" :label="'Download '.$document->type->label" :href="route('bookings.document', [$booking, $document])" /><x-ui.icon-button icon="x" :label="'Remove '.$document->type->label" wire:click="removeDocument({{ $document->id }})" wire:confirm="Remove this {{ $document->type->label }} file from the booking?" />
                            @else<x-ui.badge colour="success">Uploaded</x-ui.badge>@endif</li>
                    @endforeach
                    @if ($missing->isEmpty() && $booking->documents->isEmpty())<li class="text-muted">None.</li>@endif
                </ul>
                <p class="mt-3 text-xs text-muted">Only admins and the CRM team can open these files. Every download is logged.</p>
            </x-ui.card>
        </div>
        <div class="flex min-w-0 flex-col gap-4">
            <x-ui.card title="Progress">
                <ol class="flex flex-col gap-3">
                    @foreach ($steps as [$label, $done, $detail, $step, $verb])
                        <li class="flex items-center gap-3"><span @class(['flex size-7 shrink-0 items-center justify-center rounded-full', 'bg-success-soft text-success-ink' => $done, 'border border-control' => ! $done])>@if ($done)<x-ui.icon name="check" class="size-4" />@endif<span class="sr-only">{{ $done ? 'Done' : 'To do' }}</span></span>
                            <span class="min-w-0 flex-1 text-sm font-semibold">{{ $label }}@if ($detail)<span class="num block break-words text-xs font-normal text-muted">{{ $detail }}</span>@endif</span>
                            @if ($mayEdit && $step)<x-ui.button size="sm" variant="secondary" :aria-label="$verb.' '.Str::lower($label)" x-on:click="{{ $open($step) }}">{{ $verb }}</x-ui.button>@endif</li>
                    @endforeach
                </ol>
            </x-ui.card>
            <x-ui.card title="Applicants">
                <x-slot:actions>@if ($mayEdit)<x-ui.button size="sm" variant="secondary" aria-label="Edit applicants" x-on:click="{{ $open('applicants') }}">Edit</x-ui.button>@endif</x-slot:actions>
                <ul class="flex flex-col gap-3 text-sm">@foreach ($booking->applicants as $applicant)<li wire:key="applicant-{{ $applicant->id }}"><b>{{ $applicant->name }}</b> <span class="text-muted">{{ $applicant->is_primary ? 'Main applicant' : ($applicant->relation ?: 'Co-applicant') }}</span><span class="num block break-words text-xs text-muted">{{ implode(' · ', array_filter([PhoneNumber::display($applicant->phone), $applicant->email])) }}</span></li>@endforeach</ul>
            </x-ui.card>
            @if ($loan)
                <x-ui.card title="Home loan"><x-slot:actions><x-ui.badge :colour="$loan->status->colour()">{{ $loan->status->label() }}</x-ui.badge></x-slot:actions>
                    <p class="num text-sm"><b>{{ $loan->bank }}</b> · {{ Money::full($loan->amount) }}</p><p class="num text-xs text-muted">{{ implode(' · ', array_filter([$loan->applied_on ? 'applied '.$loan->applied_on->format('d/m/Y') : null, $loan->sanctioned_on ? 'sanctioned '.$loan->sanctioned_on->format('d/m/Y') : null, $loan->disbursed_on ? 'disbursed '.$loan->disbursed_on->format('d/m/Y') : null])) }}</p></x-ui.card>
            @endif
            @if ($maySeeCommission)
                <x-ui.card title="Broker commission"><x-slot:actions><x-ui.badge :colour="$booking->commission->status->colour()">{{ $booking->commission->status->label() }}</x-ui.badge></x-slot:actions>
                    <p class="num text-sm"><b>{{ $booking->commission->partner->label() }}</b> · {{ Money::full($booking->commission->amount) }}</p><a class="text-[13px] font-semibold text-brand-ink underline underline-offset-2" href="{{ route('partners', ['tab' => 'commissions']) }}">Open commissions</a></x-ui.card>
            @endif
            <p class="text-xs text-muted">Looked after by {{ $booking->lead->owner->name ?? 'nobody yet' }}</p>
        </div>
    </div>
    <livewire:bookings.step-sheet />
</div>

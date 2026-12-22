@use(App\Domain\Support\Money)
@use(App\Livewire\Bookings\StepSheet)
@php [$title, $button] = StepSheet::STEPS[$step]; $today = today()->toDateString(); $from = $booking?->booked_on->toDateString(); @endphp
<div>
    <x-ui.slide-over :$title id="booking-step" wire:model="open">
        @if ($booking)
            <x-crm.sheet-form :labels="StepSheet::LABELS" :show="$showErrorSummary" :save="$button">
                <p class="num rounded-control bg-sunken px-3.5 py-3 text-sm"><b>{{ $booking->customer->name }}</b><br><span class="text-xs text-muted">{{ $booking->project->name }}, {{ $booking->unit_label }} · {{ $booking->code }}</span></p>
                @if ($step === 'payment')
                    <x-ui.input label="Amount" name="amount" prefix="₹" required wire:model="amount" placeholder="4,00,000" autocomplete="off" :hint="'Still to be paid: '.Money::full($ledger->balance)" />
                    <x-ui.date-picker label="Paid on" name="paid_on" required :value="$paid_on" :max="$today" wire:model="paid_on" />
                    <x-ui.select label="Paid by" name="mode_id" required placeholder="Choose" :options="$modes" wire:model="mode_id" />
                    <x-ui.input label="Reference" name="reference" optional wire:model="reference" placeholder="UTR or cheque number" autocomplete="off" />
                    <p class="text-xs text-muted">The money counts towards the schedule from the top. There is no need to split it.</p>
                @elseif ($step === 'void')
                    @if ($payment)<p class="num text-sm"><b>{{ Money::full($payment->amount) }}</b> of {{ $payment->paid_on->format('d/m/Y') }}</p>@endif
                    <x-ui.input label="Why" name="reason" required wire:model="reason" placeholder="e.g. Cheque bounced" autocomplete="off" />
                    <p class="text-xs text-muted">The payment no longer counts. It is kept in the audit log with your reason.</p>
                @elseif ($step === 'plan')
                    @error('milestones')<p role="alert" class="sr-only">{{ $message }}</p>@enderror
                    @foreach ($milestones as $index => $row)
                        <fieldset wire:key="milestone-{{ $index }}-{{ $row['id'] ?? 'new' }}" class="flex flex-col gap-3 border-b border-line pb-4"><legend class="sr-only">Payment {{ $index + 1 }}</legend>
                            <div class="flex items-end gap-2"><x-ui.input class="flex-1" label="Payment {{ $index + 1 }}" :name="'milestones.'.$index.'.title'" required wire:model="milestones.{{ $index }}.title" autocomplete="off" /><x-ui.icon-button icon="x" :label="'Remove payment '.($index + 1)" wire:click="removeMilestone({{ $index }})" /></div>
                            <div class="grid grid-cols-2 gap-3"><x-ui.input label="Amount" prefix="₹" :name="'milestones.'.$index.'.amount'" required wire:model.live.blur="milestones.{{ $index }}.amount" autocomplete="off" /><x-ui.date-picker label="Due" :name="'milestones.'.$index.'.due_on'" optional :value="$row['due_on']" wire:model="milestones.{{ $index }}.due_on" /></div>
                        </fieldset>
                    @endforeach
                    <x-ui.button variant="secondary" icon="plus" class="self-start" wire:click="addMilestone">Add payment</x-ui.button>
                    @php $gap = $booking->agreement_value - $planTotal; @endphp
                    <p class="num text-sm font-semibold {{ $gap ? 'text-danger-ink' : 'text-success-ink' }}" aria-live="polite">Total {{ Money::full($planTotal) }} of {{ Money::full($booking->agreement_value) }}{{ $gap ? ' · '.Money::full(abs($gap)).($gap > 0 ? ' missing' : ' too much') : '' }}</p>
                @elseif ($step === 'applicants')
                    @foreach ($applicants as $index => $row)
                        <fieldset wire:key="applicant-{{ $index }}-{{ $row['id'] ?? 'new' }}" class="flex flex-col gap-3 border-b border-line pb-4">
                            <legend class="mb-2 flex w-full items-center justify-between text-sm font-semibold">{{ $index ? 'Co-applicant '.$index : 'Main applicant' }}</legend>
                            <x-ui.input label="Name" :name="'applicants.'.$index.'.name'" required wire:model="applicants.{{ $index }}.name" autocomplete="off" />
                            @if ($index)<x-ui.input label="Relation" :name="'applicants.'.$index.'.relation'" optional wire:model="applicants.{{ $index }}.relation" placeholder="e.g. Spouse" autocomplete="off" />@endif
                            <x-ui.input label="Mobile" :name="'applicants.'.$index.'.phone'" optional inputmode="tel" wire:model="applicants.{{ $index }}.phone" autocomplete="off" />
                            <x-ui.input label="Email" :name="'applicants.'.$index.'.email'" type="email" optional wire:model="applicants.{{ $index }}.email" autocomplete="off" />
                            @if ($index)<x-ui.button size="sm" variant="ghost" class="self-start" wire:click="removeApplicant({{ $index }})">Remove co-applicant {{ $index }}</x-ui.button>@endif
                        </fieldset>
                    @endforeach
                    @if (count($applicants) < 6)<x-ui.button variant="secondary" icon="plus" class="self-start" wire:click="addApplicant">Add co-applicant</x-ui.button>@endif
                @elseif ($step === 'loan')
                    <x-ui.input label="Bank" name="bank" required wire:model="bank" placeholder="e.g. HDFC" autocomplete="off" />
                    <x-ui.input label="Loan amount" name="loan_amount" prefix="₹" required wire:model="loan_amount" placeholder="30 L" autocomplete="off" />
                    <x-ui.chips label="Status" name="loan_status" required :columns="3" :options="\App\Enums\LoanStatus::choices()" wire:model="loan_status" />
                    <x-ui.date-picker label="Applied on" name="applied_on" optional :value="$applied_on" :max="$today" wire:model="applied_on" hint="An alert is sent if there is no sanction after 15 days" />
                    <x-ui.date-picker label="Sanctioned on" name="sanctioned_on" optional :value="$sanctioned_on" :max="$today" wire:model="sanctioned_on" />
                    <x-ui.date-picker label="Disbursed on" name="disbursed_on" optional :value="$disbursed_on" :max="$today" wire:model="disbursed_on" />
                @elseif ($step === 'document')
                    <x-ui.select label="Kind" name="type_id" required placeholder="Choose" :options="$types" wire:model="type_id" />
                    <x-ui.file label="File" name="file" required accept="application/pdf,image/jpeg,image/png" wire:model="file" hint="PDF, JPG or PNG under 10 MB" :chosen="$file ? 1 : 0" />
                @elseif ($step === 'cancel')
                    <x-ui.banner type="danger">Unit {{ $booking->unit_label }} goes back on sale, the lead becomes Lost and any broker commission is reversed. This can't be undone.</x-ui.banner>
                    <x-ui.input label="Why" name="reason" required wire:model="reason" placeholder="e.g. Loan refused" autocomplete="off" />
                    <x-ui.input label="Refund" name="refund_amount" prefix="₹" required wire:model="refund_amount" autocomplete="off" :hint="Money::full($ledger->received).' was received. Enter 0 for no refund.'" />
                    <x-ui.date-picker label="Paid back on" name="refunded_on" optional :value="$refunded_on" :max="$today" wire:model="refunded_on" hint="Leave empty if it is not paid yet" />
                @elseif ($step === 'refund')
                    <p class="num text-sm">Refund of <b>{{ Money::full((int) $booking->refund_amount) }}</b></p>
                    <x-ui.date-picker label="Paid back on" name="refunded_on" required :value="$refunded_on" :max="$today" wire:model="refunded_on" />
                @else
                    <x-ui.date-picker :label="['agreement' => 'Signed on', 'registration' => 'Registered on', 'handover' => 'Handed over on'][$step]" name="on" required :value="$on" :min="$from" :max="$today" wire:model="on" />
                    @if ($step === 'registration')
                        <x-ui.input label="Sub-registrar office" name="office" required wire:model="office" autocomplete="off" />
                        <x-ui.input label="Document number" name="document_number" required wire:model="document_number" autocomplete="off" />
                        <p class="text-xs text-muted">The unit becomes Sold, and the booking can't be cancelled after this.</p>
                    @endif
                @endif
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>

@use(App\Domain\Support\DateText)
@use(App\Enums\{VisitInterest, VisitNextStep})
<div>
    <x-ui.slide-over title="Visit feedback" id="visit-feedback" wire:model="open">
        @if ($visit)
            <x-crm.sheet-form :labels="\App\Livewire\Visits\FeedbackSheet::LABELS" :show="$showErrorSummary" save="Save and finish">
                <p class="rounded-control bg-sunken px-3.5 py-3 text-sm"><b>{{ $visit->customer->name }}</b><br><span class="num text-xs text-muted">{{ $visit->projectName() }} · {{ DateText::moment($visit->scheduled_at) }}@if ($visit->checked_in_at) · arrived {{ DateText::time($visit->checked_in_at) }}@endif</span></p>
                <x-ui.chips label="Interest" name="interest" required :columns="3" :options="VisitInterest::choices()" wire:model="interest" />
                @if ($units)
                    <div class="flex flex-col gap-2">
                        <x-ui.combobox label="Units shown" name="unit_ids" optional :options="$units" :value="$unit_pick" wire:model.live="unit_pick" placeholder="Add a unit…" />
                        @if ($unit_ids)<ul class="flex flex-wrap gap-2">@foreach ($unit_ids as $id)<li wire:key="shown-{{ $id }}" class="num flex items-center rounded-full bg-brand-soft pl-3.5 text-sm font-semibold text-brand-ink">{{ $units[$id] ?? '' }}<x-ui.icon-button icon="x" :label="'Remove '.($units[$id] ?? 'unit')" class="text-brand-ink" wire:click="removeUnit({{ $id }})" /></li>@endforeach</ul>@endif
                    </div>
                @endif
                <fieldset><legend class="mb-1.5 text-[13px] font-semibold">Objections <span class="font-normal text-muted">(optional)</span></legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($objections as $id => $label)<label wire:key="objection-{{ $id }}" class="cursor-pointer"><input type="checkbox" value="{{ $id }}" wire:model="objection_ids" class="peer sr-only"><span class="flex min-h-control items-center rounded-full border border-line px-3.5 text-sm peer-checked:border-brand peer-checked:bg-brand-soft peer-checked:font-semibold peer-checked:text-brand-ink peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand">{{ $label }}</span></label>@endforeach
                    </div>
                </fieldset>
                <x-ui.textarea label="What they liked" name="liked" optional rows="2" wire:model="liked" />
                <x-ui.select label="Who decides" name="decision_maker_id" optional placeholder="Not known" :options="$decisionMakers" wire:model="decision_maker_id" />
                <x-ui.chips label="Loan needed" name="needs_loan" optional :options="['yes' => 'Yes', 'no' => 'No']" wire:model.live="needs_loan" />
                @if ($needs_loan === 'yes')<x-ui.input label="Loan amount, roughly" name="loan_amount" optional prefix="₹" wire:model="loan_amount" placeholder="30 L" autocomplete="off" />@endif
                <x-ui.chips label="Next step" name="next_step" required :options="VisitNextStep::choices()" wire:model.live="next_step" />
                @if ($next_step === VisitNextStep::Lost->value)
                    <x-ui.select label="Reason" name="reason_id" required placeholder="Choose a reason" :options="$reasons" wire:model="reason_id" />
                @elseif ($next_step)
                    <x-crm.date-time :label="$next_step === VisitNextStep::SecondVisit->value ? 'Visit date' : 'Call on'" :date="$next_date" />
                @endif
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>

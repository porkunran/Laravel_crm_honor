@use(App\Domain\Support\{DateText, Money})
@use(App\Enums\UnitStatus)
<div>
    <x-ui.slide-over :title="$unit ? 'Unit '.$unit->number : 'Unit'" id="unit" wire:model="open">
        @if ($unit)
            @php
                $facts = ['Type' => $unit->configuration->name(), 'Tower and floor' => implode(', ', array_filter([$unit->tower ? 'Tower '.$unit->tower->name : null, $unit->floor === 0 ? 'Ground floor' : 'Floor '.$unit->floor])), 'Saleable area' => number_format($unit->saleable_sqft).' sq ft', 'Carpet area' => number_format($unit->carpet_sqft).' sq ft', 'Facing' => $unit->facing?->label, 'Rate' => '₹'.number_format((float) $unit->configuration->rate_per_saleable_sqft).' per saleable sq ft'];
            @endphp
            @if ($mode === 'view')
                <div class="flex flex-1 flex-col gap-4 overflow-y-auto p-5">
                    <div class="flex items-center justify-between gap-3"><p class="num text-2xl font-bold">{{ Money::full($unit->price()) }}</p><x-ui.badge :colour="$unit->status->colour()">{{ $unit->status->label() }}</x-ui.badge></div>
                    <p class="-mt-3 text-xs text-muted">Before GST, registration and other charges</p>
                    <dl class="grid grid-cols-2 gap-3 text-sm">@foreach ($facts as $label => $value)<div><dt class="text-xs text-muted">{{ $label }}</dt><dd class="num font-semibold">{{ $value ?: 'Not set' }}</dd></div>@endforeach</dl>

                    @if ($unit->status === UnitStatus::Blocked)
                        <x-ui.banner type="warning"><b>Blocked until {{ $unit->blocked_until ? DateText::moment($unit->blocked_until) : 'released' }}</b><br>By {{ $unit->blocker->name ?? 'a colleague' }}@if ($maySeeLead) for <a class="font-semibold underline underline-offset-2" href="{{ route('leads.show', $unit->blockedLead) }}">{{ $unit->blockedLead->customer->name }}</a>@endif</x-ui.banner>
                        <div class="flex flex-col gap-2">
                            @if ($unit->blockedLead && auth()->user()->can('update', $unit->blockedLead))<x-ui.button wire:click="bookHeld">Record booking</x-ui.button>@endif
                            @can('extendBlock', $unit)<x-ui.button variant="secondary" wire:click="start('hold')">Hold longer</x-ui.button>@endcan
                            @can('release', $unit)<x-ui.button variant="secondary" wire:click="release" wire:confirm="Release unit {{ $unit->number }}? Others can then block or book it." loading="release">Release unit</x-ui.button>@endcan
                        </div>
                    @elseif ($unit->status === UnitStatus::Available)
                        <div class="flex flex-col gap-2">
                            <x-ui.button wire:click="start('block')">Block for a lead (48 hours)</x-ui.button>
                            <x-ui.button variant="secondary" wire:click="start('book')">Record booking</x-ui.button>
                        </div>
                        @can('update', $unit)
                            <div class="flex gap-2 border-t border-line pt-4"><x-ui.button size="sm" variant="secondary" icon="edit" wire:click="start('edit')">Edit unit</x-ui.button><x-ui.button size="sm" variant="ghost" wire:click="remove" wire:confirm="Remove unit {{ $unit->number }} from this project?" loading="remove">Remove</x-ui.button></div>
                        @endcan
                    @elseif ($maySeeBooking)
                        <x-ui.banner icon="check">{{ $unit->status->label() }} by <b>{{ $unit->booking->customer->name }}</b> on {{ $unit->booking->booked_on->format('d/m/Y') }}</x-ui.banner>
                        <x-ui.button variant="secondary" :href="route('bookings.show', $unit->booking)">Open booking {{ $unit->booking->code }}</x-ui.button>
                    @endif
                </div>
            @else
                <x-crm.sheet-form :labels="\App\Livewire\Projects\UnitSheet::LABELS" :show="$showErrorSummary" :save="['block' => 'Block unit', 'book' => 'Next: booking details', 'hold' => 'Hold longer'][$mode] ?? 'Save'">
                    @if (in_array($mode, ['block', 'book'], true))
                        <p class="num text-sm text-muted">{{ $unit->configuration->name() }} · {{ number_format($unit->saleable_sqft) }} sq ft · {{ Money::short($unit->price()) }}</p>
                        <x-ui.combobox wire:key="lead-{{ $mode }}" label="Lead" name="lead_id" required :options="$leads" :value="$lead_id" wire:model="lead_id" placeholder="Search your open leads…" hint="Open leads for this project, or with no project yet" />
                        @if ($mode === 'block')<p class="text-xs text-muted">The unit is held for 48 hours, then it is available again by itself.</p>@endif
                    @elseif ($mode === 'hold')
                        <div class="grid grid-cols-[3fr_2fr] gap-3"><x-ui.date-picker label="Hold until" name="until_date" required :value="$until_date" :min="today()->toDateString()" :max="$latestHold->toDateString()" wire:model="until_date" /><x-ui.input label="Time" name="until_time" type="time" required wire:model="until_time" /></div>
                        <p class="text-xs text-muted">Until {{ $latestHold->format('d/m/Y') }} at the latest.</p>
                    @else
                        <x-ui.select label="Unit type" name="unit_configuration_id" required :options="$types" wire:model="unit_configuration_id" />
                        <div class="grid grid-cols-2 gap-3">
                            <x-ui.input label="Unit number" name="number" required wire:model="number" autocomplete="off" /><x-ui.input label="Floor" name="floor" inputmode="numeric" wire:model="floor" autocomplete="off" />
                            <x-ui.input label="Saleable area" name="saleable_sqft" required inputmode="numeric" suffix="sq ft" wire:model="saleable_sqft" autocomplete="off" /><x-ui.input label="Carpet area" name="carpet_sqft" required inputmode="numeric" suffix="sq ft" wire:model="carpet_sqft" autocomplete="off" />
                        </div>
                        <x-ui.select label="Facing" name="facing_id" optional placeholder="Not set" :options="$facings" wire:model="facing_id" />
                    @endif
                </x-crm.sheet-form>
            @endif
        @endif
    </x-ui.slide-over>
</div>

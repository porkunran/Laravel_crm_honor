@use(App\Domain\Support\DateText)
@use(App\Enums\PickupKind)
@php $title = ['pick' => 'Plan a site visit', 'plan' => $missed ? 'Fix a new date' : 'Plan a site visit', 'view' => 'Site visit', 'move' => 'Move visit', 'cancel' => 'Cancel visit'][$mode]; @endphp
<div>
    <x-ui.slide-over :$title id="visit" wire:model="open">
        @if ($visit)
            @php $late = $visit->needsFeedback(); @endphp
            @if ($mode === 'view')
                <div class="flex flex-1 flex-col gap-4 overflow-y-auto p-5">
                    <div><p class="text-lg font-bold">{{ $visit->customer->name }}</p>
                        <p class="num text-sm text-muted">{{ $visit->projectName() }} · {{ DateText::moment($visit->scheduled_at) }}</p></div>
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        @foreach (['People coming' => $visit->visitors, 'Travel' => $visit->pickup->label().($visit->pickup_address ? ': '.$visit->pickup_address : ''), 'With' => $visit->assignee->name ?? 'Nobody yet', 'Confirmed' => $visit->confirmed_at ? $visit->confirmed_at->format('d/m/Y') : 'Not yet', 'Note' => $visit->note] as $label => $value)
                            @if ($value)<div @class(['col-span-2' => $label === 'Note'])><dt class="text-xs text-muted">{{ $label }}</dt><dd class="num font-semibold">{{ $value }}</dd></div>@endif
                        @endforeach
                    </dl>
                    @if ($visit->checked_in_at)
                        <x-ui.banner type="success">Arrived at {{ DateText::time($visit->checked_in_at) }}@if ($visit->check_in_latitude) · location recorded @endif</x-ui.banner>
                        <x-ui.button size="lg" wire:click="feedback">Give feedback and finish</x-ui.button>
                    @else
                        @if ($late)<x-ui.banner type="warning">The visit time has passed. Say what happened.</x-ui.banner>@endif
                        @if ($visit->scheduled_at->isToday() || $late)
                            <div class="flex flex-col gap-2" x-data="{ asking: false, arrive() { if (! navigator.geolocation) return $wire.checkIn(); this.asking = true; navigator.geolocation.getCurrentPosition((place) => { this.asking = false; $wire.checkIn(place.coords.latitude, place.coords.longitude) }, () => { this.asking = false; $wire.checkIn() }, { timeout: 8000 }) } }">
                                <x-ui.button size="lg" x-on:click="arrive()" loading="checkIn" x-bind:disabled="asking">They have arrived</x-ui.button>
                                <p class="text-xs text-muted">Your phone may ask to share its location. You can refuse; the arrival is saved either way.</p>
                                <x-ui.button variant="secondary" wire:click="feedback">Visit is over: give feedback</x-ui.button>
                            </div>
                        @endif
                        <div class="grid grid-cols-2 gap-2">
                            @unless ($visit->confirmed_at || $late)<x-ui.button variant="secondary" icon="check" wire:click="confirm" loading="confirm">Confirmed</x-ui.button>@endunless
                            @unless ($late)<x-ui.button variant="secondary" icon="whatsapp" wire:click="whatsApp" loading="whatsApp" loading-text="Opening…">Send details</x-ui.button>@endunless
                            <x-ui.button variant="secondary" icon="calendar" wire:click="switchTo('move')">Move</x-ui.button>
                            @if ($late)<x-ui.button variant="secondary" wire:click="noShow" wire:confirm="Mark {{ $visit->customer->name }} as a no-show?" loading="noShow">No-show</x-ui.button>
                            @else<x-ui.button variant="secondary" icon="x" wire:click="switchTo('cancel')">Cancel visit</x-ui.button>@endif
                        </div>
                    @endif
                    <a href="{{ route('leads.show', $lead) }}" class="text-sm font-semibold text-brand-ink underline underline-offset-2">Open lead {{ $lead->code }}</a>
                </div>
            @else
                <x-crm.sheet-form :labels="\App\Livewire\Visits\VisitSheet::LABELS" :show="$showErrorSummary" :save="$mode === 'move' ? 'Move visit' : 'Cancel visit'">
                    <p class="rounded-control bg-sunken px-3.5 py-3 text-sm"><b>{{ $visit->customer->name }}</b><br><span class="num text-xs text-muted">{{ $visit->projectName() }} · {{ DateText::moment($visit->scheduled_at) }}</span></p>
                    @if ($mode === 'move')
                        <x-crm.date-time label="New date" :date="$next_date" />
                        <x-ui.input label="Why" name="reason" optional wire:model="reason" placeholder="e.g. Customer is travelling" autocomplete="off" />
                    @else
                        <x-ui.input label="Why" name="reason" required wire:model="reason" placeholder="e.g. Family function" autocomplete="off" />
                        <p class="text-xs text-muted">The lead stays open. A call to fix a new date is planned for tomorrow at 10 am.</p>
                    @endif
                </x-crm.sheet-form>
            @endif
        @elseif ($lead && $mode === 'plan')
            <x-crm.sheet-form :labels="\App\Livewire\Visits\VisitSheet::LABELS" :show="$showErrorSummary" save="Plan visit">
                @if ($missed)<x-ui.banner type="warning">Marked as a no-show. Choose a new date now, or close this: a call to them is planned.</x-ui.banner>@endif
                <p class="text-sm"><b>{{ $lead->customer->name }}</b> · {{ $lead->projectName() }}</p>
                @unless ($lead->project_id)<x-ui.select label="Project to see" name="project_id" optional placeholder="Decide later" :options="$projects" wire:model="project_id" />@endunless
                <x-crm.date-time label="Visit date" :date="$next_date" />
                <x-ui.input label="People coming" name="visitors" type="number" min="1" max="20" required wire:model="visitors" />
                <x-ui.chips label="Travel" name="pickup" required :options="PickupKind::choices()" wire:model.live="pickup" />
                @if ($pickup === 'cab')<x-ui.input label="Pickup address" name="pickup_address" required wire:model="pickup_address" autocomplete="off" />@endif
                @if ($others)
                    <fieldset><legend class="text-[13px] font-semibold">See on the same trip <span class="font-normal text-muted">(optional)</span></legend>
                        @foreach ($others as $id => $name)<label wire:key="also-{{ $id }}" class="flex min-h-control cursor-pointer items-center gap-3 text-sm"><input type="checkbox" value="{{ $id }}" wire:model="also" class="size-5 accent-brand">{{ $name }}</label>@endforeach
                    </fieldset>
                @endif
                <x-ui.textarea label="Note" name="note" optional rows="2" wire:model="note" />
                <p class="text-xs text-muted">{{ $lead->customer->email ? 'The customer gets the details by email, and reminders a day and 2 hours before.' : 'No email on file, so remind the customer on WhatsApp. You will be alerted a day and 2 hours before.' }}</p>
            </x-crm.sheet-form>
        @elseif ($open && $mode === 'pick')
            <x-crm.sheet-form :labels="\App\Livewire\Visits\VisitSheet::LABELS" :show="$showErrorSummary" save="Next">
                @if ($next_date)<p class="num text-sm text-muted">For {{ \Carbon\CarbonImmutable::parse($next_date)->format('l, d/m/Y') }}</p>@endif
                <x-ui.combobox label="Lead" name="picked" required :options="$choices" :value="$picked" wire:model.live="picked" placeholder="Search your open leads…" />
            </x-crm.sheet-form>
        @elseif ($open)
            <div class="p-5"><x-ui.empty-state title="This visit has been closed" icon="check">Close this panel and refresh the page.</x-ui.empty-state></div>
        @endif
    </x-ui.slide-over>
</div>

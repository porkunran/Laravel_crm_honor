@use(App\Domain\Reports\RecordLink)
@use(App\Domain\Support\Money)
@use(App\Enums\Measure)
@php
    $per = fn (int $spend, int $count) => $spend === 0 ? '–' : ($count === 0 ? 'none' : Money::full(intdiv($spend, $count)));
    $return = fn (int $spend, int $value) => $spend === 0 ? '–' : ($value === 0 ? '0' : number_format($value / $spend, $value / $spend < 10 ? 1 : 0)).'×';
@endphp
<div class="flex flex-col gap-5">
    <x-layout.page-header title="Reports">
        <x-ui.button variant="secondary" icon="plus" wire:click="editCampaign">Add campaign</x-ui.button>
        <x-ui.button icon="rupee" wire:click="enterSpend">Enter spend</x-ui.button>
    </x-layout.page-header>
    <x-crm.report-tabs current="reports.marketing" />
    <div class="flex flex-wrap items-center gap-3">
        <label><span class="sr-only">Period</span><select wire:model.live="period" class="control">@foreach (\App\Livewire\Marketing\Index::PERIODS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
        <p class="num text-xs text-muted" aria-live="polite">{{ $shown->label() }}</p>
    </div>

    @if ($missing->isNotEmpty())
        <x-ui.banner type="warning" icon="rupee">No spend entered last month for {{ $missing->pluck('name')->take(3)->implode(', ') }}@if ($missing->count() > 3) and {{ $missing->count() - 3 }} more @endif. Costs below are too low until it is.</x-ui.banner>
    @endif

    @if ($findings['best'] || $findings['none'])
        <div class="grid gap-3 md:grid-cols-2">
            @if ($findings['best'])<x-ui.card title="Best value"><p class="num text-sm"><b>{{ $findings['best']['name'] }}</b> brings a booking for {{ Money::full($findings['best']['cost']) }}, the lowest of all paid sources.</p></x-ui.card>@endif
            @if ($findings['none'])<x-ui.card title="Paid, but no booking yet"><ul class="num text-sm">@foreach ($findings['none'] as $row)<li class="flex justify-between gap-3"><span>{{ $row['name'] }}</span><b>{{ Money::full($row['spend']) }}</b></li>@endforeach</ul></x-ui.card>@endif
        </div>
    @endif

    <section class="flex flex-col gap-3"><h2 class="text-base font-semibold">By source</h2>
        <x-ui.table label="Cost by source" :columns="['Source', 'Spend', 'Leads', 'Per lead', 'Visits', 'Per visit', 'Bookings', 'Per booking', 'Booking value', 'Return']">
            @forelse ($sources as $row)
                @php [$leads, $visits, $bookings, $value] = array_map($row['numbers']->get(...), [Measure::Leads, Measure::VisitsDone, Measure::Bookings, Measure::BookingValue]); @endphp
                <tr wire:key="source-{{ $row['id'] }}" class="num">
                    <td class="whitespace-nowrap font-semibold">{{ $row['name'] }}</td>
                    <td class="whitespace-nowrap">{{ $row['spend'] ? Money::full($row['spend']) : '–' }}@if ($row['commission'])<span class="block text-xs text-muted">{{ $row['commission'] === $row['spend'] ? 'broker commission' : Money::full($row['commission']).' broker commission' }}</span>@endif</td>
                    @foreach ([[Measure::Leads, $leads], [Measure::VisitsDone, $visits], [Measure::Bookings, $bookings]] as [$measure, $count])<td><x-crm.count :numbers="$row['numbers']" :$measure :$scope :period="$shown" :source="$row['id']" /></td><td class="whitespace-nowrap">{{ $per($row['spend'], $count) }}</td>@endforeach
                    <td class="whitespace-nowrap">{{ $value ? Money::short($value) : '–' }}</td><td class="font-semibold">{{ $return($row['spend'], $value) }}</td>
                </tr>
            @empty<tr><td colspan="10" class="text-center text-muted">No leads or spend in this period</td></tr>@endforelse
        </x-ui.table>
    </section>

    <section class="flex flex-col gap-3"><h2 class="text-base font-semibold">By campaign</h2>
        @if (! $campaigns)
            <x-ui.card as="div"><x-ui.empty-state title="No campaigns yet" icon="megaphone">Facebook and Instagram campaigns appear by themselves with their first lead. Add portal packages such as 99acres here.</x-ui.empty-state></x-ui.card>
        @else
            <x-ui.table label="Cost by campaign" :columns="['Campaign', 'Spend', 'Leads', 'Per lead', 'Visits', 'Per visit', 'Bookings', 'Per booking', 'Booking value', 'Return', '']">
                @foreach ($campaigns as $row)
                    @php $campaign = $row['campaign']; $numbers = $row['numbers']; @endphp
                    <tr wire:key="campaign-{{ $campaign->id }}" class="num">
                        <td class="font-semibold">{{ $campaign->name }}<span class="block text-xs font-normal text-muted">{{ $campaign->source->name }}@if ($campaign->ends_on), until {{ $campaign->ends_on->format('d/m/Y') }}@endif</span></td>
                        <td class="whitespace-nowrap">{{ $row['spend'] ? Money::full($row['spend']) : '–' }}</td>
                        @if ($numbers)
                            @foreach ([Measure::Leads, Measure::VisitsDone, Measure::Bookings] as $measure)<td><x-crm.count :$numbers :$measure :$scope :period="$shown" :facts="['campaign' => $campaign->id]" /></td><td class="whitespace-nowrap">{{ $per($row['spend'], $numbers->get($measure)) }}</td>@endforeach
                            <td class="whitespace-nowrap">{{ $numbers->get(Measure::BookingValue) ? Money::short($numbers->get(Measure::BookingValue)) : '–' }}</td><td class="font-semibold">{{ $return($row['spend'], $numbers->get(Measure::BookingValue)) }}</td>
                        @else
                            <td colspan="8" class="text-xs text-muted">Its leads don't name the campaign. See the source above.</td>
                        @endif
                        <td><x-ui.icon-button icon="edit" :label="'Edit '.$campaign->name" wire:click="editCampaign({{ $campaign->id }})" /></td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </section>
    <p class="text-xs text-muted">Visits and bookings count in the month they happen, so they may come from leads of an earlier month. Return is booking value divided by spend; a cancelled booking still counts, but its broker commission does not.</p>

    <x-ui.slide-over :title="$form === 'spend' ? 'Enter spend' : ($campaignId ? 'Edit campaign' : 'Add campaign')" id="marketing" wire:model="open">
        @if ($open)
            <x-crm.sheet-form :labels="\App\Livewire\Marketing\Index::LABELS + $running->mapWithKeys(fn ($campaign) => ['amounts.'.$campaign->id => $campaign->name])->all()" :show="$showErrorSummary" :save="$form === 'spend' ? 'Save spend' : 'Save campaign'">
                @if ($form === 'spend')
                    <x-ui.select label="Month" name="month" required :options="$months" wire:model.live="month" />
                    @forelse ($running as $campaign)
                        <x-ui.input wire:key="amount-{{ $month }}-{{ $campaign->id }}" :label="$campaign->name" :name="'amounts.'.$campaign->id" :hint="$campaign->source->name" prefix="₹" inputmode="decimal" placeholder="25,000" wire:model="amounts.{{ $campaign->id }}" autocomplete="off" />
                    @empty<p class="text-sm text-muted">No campaign ran in this month. Add one first.</p>@endforelse
                @else
                    <x-ui.select label="Source" name="source_id" required placeholder="Choose a source" :options="$options" wire:model="source_id" :disabled="(bool) $campaignId" :hint="$campaignId ? 'The source of a campaign stays' : null" />
                    <x-ui.input label="Name" name="name" required wire:model="name" autocomplete="off" hint="For Facebook and Instagram, exactly as in Ads Manager" />
                    <x-ui.date-picker label="Starts on" name="starts_on" optional :value="$starts_on" wire:model="starts_on" />
                    <x-ui.date-picker label="Ends on" name="ends_on" optional :value="$ends_on" wire:model="ends_on" />
                @endif
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>

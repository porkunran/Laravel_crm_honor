@use(App\Domain\Support\Money)
@use(App\Enums\CommissionType)
@php $title = ['broker' => $partner ? 'Edit broker' : 'Add broker', 'rates' => 'Commission rates', 'approve' => 'Approve commission', 'pay' => 'Record commission payment'][$step]; @endphp
<div>
    <x-ui.slide-over :$title id="partner" wire:model="open">
        @if ($step === 'rates' && ! $maySetRates && $partner)
            <div class="flex flex-col gap-3 overflow-y-auto p-5 text-sm"><p><b>{{ $partner->label() }}</b></p>
                <ul class="divide-y divide-line">@foreach ($projects as $project)@php $own = $rates->get($project->id); @endphp<li class="flex justify-between gap-3 py-2.5"><span>{{ $project->name }}</span><b class="num">{{ $own ? $own->commission_type->describe((float) $own->commission_value) : ($project->commission_type?->describe((float) $project->commission_value) ?? 'Not set') }}</b></li>@endforeach</ul>
                <p class="text-xs text-muted">Only an admin can change commission rates.</p></div>
        @elseif ($open)
            <x-crm.sheet-form :labels="\App\Livewire\Partners\PartnerSheet::LABELS" :show="$showErrorSummary" :save="['broker' => 'Save broker', 'rates' => 'Save rate', 'approve' => 'Approve', 'pay' => 'Save payment'][$step]">
                @if ($step === 'broker')
                    <x-ui.input label="Name" name="name" required wire:model="name" autocomplete="off" />
                    <x-ui.input label="Firm" name="firm" optional wire:model="firm" autocomplete="off" />
                    <x-ui.input label="Mobile" name="mobile" required inputmode="tel" wire:model="mobile" placeholder="98400 12345" autocomplete="off" />
                    <x-ui.input label="Email" name="email" type="email" optional wire:model="email" autocomplete="off" />
                    <x-ui.input label="RERA number" name="rera_number" optional wire:model="rera_number" autocomplete="off" />
                    <x-ui.toggle label="Active" name="is_active" wire:model="is_active" hint="Inactive brokers can't be chosen on new leads. Credit they already have stays." />
                @elseif ($step === 'rates')
                    <p class="text-sm"><b>{{ $partner?->label() }}</b></p>
                    <x-ui.select label="Project" name="project_id" required placeholder="Choose a project" :options="$projects->pluck('name', 'id')->all()" wire:model.live="project_id" />
                    @if ($project_id !== '')
                        @php $project = $projects->find((int) $project_id); @endphp
                        <x-ui.select label="Commission" name="rate_type" :placeholder="'Same as the project: '.($project?->commission_type?->describe((float) $project->commission_value) ?? 'not set')" :options="CommissionType::choices()" wire:model.live="rate_type" />
                        @if ($rate_type !== '')<x-ui.input label="Rate" name="rate_value" required inputmode="decimal" :prefix="$rate_type === 'fixed' ? '₹' : null" :suffix="$rate_type === 'percent' ? '%' : null" wire:model="rate_value" autocomplete="off" />@endif
                    @endif
                    @if ($rates->isNotEmpty())<section><h3 class="text-[13px] font-semibold">Own rates</h3><ul class="num mt-1 text-sm">@foreach ($rates as $rate)<li class="flex justify-between py-1.5"><span>{{ $projects->find($rate->project_id)?->name }}</span><b>{{ $rate->commission_type->describe((float) $rate->commission_value) }}</b></li>@endforeach</ul></section>@endif
                    <p class="text-xs text-muted">New bookings use these rates. Commissions already made keep theirs.</p>
                @elseif ($commission)
                    <p class="num rounded-control bg-sunken px-3.5 py-3 text-sm"><b>{{ $commission->partner->label() }}</b><br><span class="text-xs text-muted">{{ $commission->booking->customer->name }} · {{ $commission->project->name }}, {{ $commission->booking->unit_label }} · {{ Money::short($commission->booking->agreement_value) }}</span></p>
                    @if ($step === 'approve')
                        <x-ui.input label="Amount" name="amount" prefix="₹" required wire:model="amount" autocomplete="off" :hint="$commission->commission_type ? 'Worked out at '.$commission->commission_type->describe((float) $commission->commission_value) : 'No rate was set, so enter the agreed amount'" />
                    @else
                        <p class="num text-lg font-bold">{{ Money::full($commission->amount) }}</p>
                        <x-ui.date-picker label="Paid on" name="paid_on" required :value="$paid_on" :max="today()->toDateString()" wire:model="paid_on" />
                        <x-ui.input label="Reference" name="reference" required wire:model="reference" placeholder="UTR or cheque number" autocomplete="off" />
                    @endif
                @endif
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>

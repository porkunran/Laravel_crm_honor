@use(App\Actions\Inventory\ChangePrices)
<div>
    <x-ui.slide-over title="Change prices" id="prices" wire:model="open">
        @if ($open)
            <x-crm.sheet-form :labels="\App\Livewire\Projects\PriceSheet::LABELS" :show="$showErrorSummary" save="Save new prices">
                <x-ui.segments label="How to change" name="how" :options="\App\Livewire\Projects\PriceSheet::WAYS" wire:model.live="how" />
                <x-ui.input :label="['percent' => 'Percentage', 'amount' => 'Amount per sq ft', 'set' => 'New rate per saleable sq ft'][$how] ?? 'Value'" name="value" required inputmode="text" :prefix="$how === 'percent' ? null : '₹'" :suffix="$how === 'percent' ? '%' : null" wire:model.live.debounce.400ms="value" autocomplete="off" :hint="$how === 'set' ? null : 'Use - to lower the price, such as -2'" />
                <fieldset>
                    <legend class="text-[13px] font-semibold">Unit types</legend>
                    @foreach ($configurations as $type)
                        @php $new = is_numeric($value) && in_array((string) $type->id, array_map(strval(...), $types), true) ? ChangePrices::newRate((float) $type->rate_per_saleable_sqft, $how, (float) $value) : null; @endphp
                        <label wire:key="price-{{ $type->id }}" class="flex min-h-control-lg cursor-pointer items-center gap-3 border-b border-line text-sm last:border-b-0">
                            <input type="checkbox" value="{{ $type->id }}" wire:model.live="types" class="size-5 accent-brand">
                            <span class="min-w-0 flex-1"><b>{{ $type->name() }}</b><span class="num block text-xs text-muted">{{ $type->sizeLabel() }}</span></span>
                            <span class="num text-right">₹{{ number_format((float) $type->rate_per_saleable_sqft) }}@if ($new !== null && $new > 0)<b class="block text-brand-ink"><span aria-hidden="true">→</span><span class="sr-only">becomes</span> ₹{{ number_format($new, $new == floor($new) ? 0 : 2) }}</b>@endif</span>
                        </label>
                    @endforeach
                </fieldset>
                <p class="text-xs text-muted">Bookings already made keep their price.</p>
                @if ($history->isNotEmpty())
                    <section><h3 class="text-[13px] font-semibold">Last changes</h3>
                        <ul class="num mt-1 text-xs text-muted">@foreach ($history as $price)<li>{{ $price->created_at->format('d/m/Y') }} · {{ $price->configuration->name() }} · ₹{{ number_format((float) $price->previous_rate) }} to ₹{{ number_format((float) $price->rate_per_saleable_sqft) }} · {{ $price->changedBy->name ?? 'CRM' }}</li>@endforeach</ul>
                    </section>
                @endif
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>

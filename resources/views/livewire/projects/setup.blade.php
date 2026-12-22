@use(App\Enums\CommissionType)
@php $labels = \App\Livewire\Projects\Setup::LABELS; $steps = \App\Livewire\Projects\Setup::STEPS; @endphp
<div class="flex w-full max-w-3xl flex-col gap-5">
    <x-layout.page-header :title="$project->name ?? 'Add project'" :description="$project?->is_draft === false ? 'Change details, unit types, units and the payment plan' : 'Saved as a draft until you finish'">
        @if ($project && ! $project->is_draft)<x-ui.button variant="secondary" :href="route('projects.show', $project)">Back to project</x-ui.button>@endif
    </x-layout.page-header>

    <ol class="grid grid-cols-4 gap-2 text-xs" aria-label="Steps">
        @foreach ($steps as $index => $label)
            <li><button type="button" wire:click="go({{ $index }})" @disabled(! $project) @if ($step === $index) aria-current="step" @endif
                @class(['flex min-h-control w-full flex-col justify-center border-t-4 text-left font-semibold disabled:cursor-not-allowed', 'border-brand text-brand-ink' => $index <= $step, 'border-line text-muted' => $index > $step])>{{ $index }} {{ $label }}</button></li>
        @endforeach
    </ol>

    @if ($step === 1)
        <x-ui.card as="div">
            <form wire:submit="saveDetails" data-guard novalidate class="flex flex-col gap-4">
                <x-ui.error-summary :show="$showErrorSummary" :$labels />
                <x-ui.input label="Project name" name="name" required wire:model.live.blur="name" autocomplete="off" placeholder="e.g. Skyline OMR" />
                <x-ui.combobox label="Location" name="locality_id" required :options="$localities" :value="$locality_id" wire:model="locality_id" placeholder="Search locations…" />
                <x-ui.input label="Address" name="address" optional wire:model.live.blur="address" autocomplete="off" hint="Sent to customers before a site visit" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.select label="Status" name="status" required :options="$statuses" wire:model="status" hint="Sold out is set by the CRM. Closed makes the project read-only." />
                    <x-ui.date-picker label="Possession" name="possession_on" optional :value="$possession_on" wire:model="possession_on" />
                    <x-ui.input label="RERA number" name="rera_number" optional wire:model.live.blur="rera_number" autocomplete="off" />
                    <x-ui.select label="Broker commission" name="commission_type" optional placeholder="Not set" :options="CommissionType::choices()" wire:model.live="commission_type" />
                    @if ($commission_type)<x-ui.input label="Commission" name="commission_value" required :prefix="$commission_type === 'fixed' ? '₹' : null" :suffix="$commission_type === 'percent' ? '%' : null" inputmode="decimal" wire:model.live.blur="commission_value" autocomplete="off" />@endif
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.file label="Photos" name="photos" optional multiple accept="image/jpeg,image/png,image/webp" wire:model="photos" hint="JPG, PNG or WebP under 10 MB each" :chosen="count($photos)" />
                    <x-ui.file label="Brochure" name="brochure" optional accept="application/pdf" wire:model="brochure" hint="One PDF under 10 MB" :chosen="$brochure ? 1 : 0" />
                </div>
                @if ($project?->media->isNotEmpty())
                    <ul class="flex flex-wrap gap-2">
                        @foreach ($project->media as $media)
                            <li wire:key="media-{{ $media->id }}" class="flex items-center gap-1 rounded-control border border-line pl-3 text-[13px]"><a class="max-w-48 truncate underline underline-offset-2" target="_blank" rel="noopener" href="{{ route('projects.media', [$project, $media]) }}">{{ $media->original_name }}</a><x-ui.icon-button icon="x" :label="'Remove '.$media->original_name" wire:click="removeMedia({{ $media->id }})" wire:confirm="Remove {{ $media->original_name }}?" /></li>
                        @endforeach
                    </ul>
                @endif

                <fieldset>
                    <legend class="text-[13px] font-semibold">Project team <span class="font-normal text-muted">(optional)</span></legend>
                    <p class="mb-1 text-xs text-muted">New leads for this project go to these people in turn. With nobody ticked, they go round all executives.</p>
                    <div class="grid sm:grid-cols-2">
                        @foreach ($people as $id => $person)
                            <label wire:key="person-{{ $id }}" class="flex min-h-control cursor-pointer items-center gap-3 text-sm"><input type="checkbox" value="{{ $id }}" wire:model="team_ids" class="size-5 accent-brand">{{ $person }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="flex gap-2.5 border-t border-line pt-4">
                    <x-ui.button size="lg" variant="secondary" class="flex-1" wire:click="saveDetails(true)" loading="saveDetails">{{ $project?->is_draft === false ? 'Save and close' : 'Save draft' }}</x-ui.button>
                    <x-ui.button size="lg" type="submit" class="flex-1" loading="saveDetails">Next: Types</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    @elseif ($step === 2)
        @if ($project->configurations->isNotEmpty())
            <ul class="flex flex-col gap-2">
                @foreach ($project->configurations as $type)
                    <li wire:key="type-{{ $type->id }}" class="flex flex-wrap items-center gap-3 rounded-card border border-line bg-surface p-4 shadow-card">
                        <div class="min-w-0 flex-1"><p class="font-semibold">{{ $type->name() }} <span class="num font-normal text-muted">· {{ $type->sizeLabel() }} saleable</span></p>
                            <p class="num text-[13px] text-muted">{{ $type->priceLabel() }} · ₹{{ number_format((float) $type->rate_per_saleable_sqft) }} saleable · ₹{{ number_format($type->carpetRate()) }} carpet</p></div>
                        <x-ui.button size="sm" variant="secondary" :aria-label="'Edit '.$type->name()" wire:click="editType({{ $type->id }})">Edit</x-ui.button>
                        @unless ($type->units_count)<x-ui.icon-button icon="x" :label="'Remove '.$type->name()" wire:click="removeType({{ $type->id }})" wire:confirm="Remove {{ $type->name() }}?" />@endunless
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($typeOpen)
            <x-ui.card :title="$typeId ? 'Edit unit type' : 'Unit type '.($project->configurations->count() + 1)">
                <form wire:submit="saveType" data-guard novalidate class="flex flex-col gap-4">
                    <x-ui.error-summary :show="$showErrorSummary" :$labels />
                    <x-ui.chips label="Bedrooms" name="bhk" required :columns="4" :options="[1 => '1 BHK', 2 => '2 BHK', 3 => '3 BHK', 4 => '4+']" wire:model="bhk" />
                    <div class="grid grid-cols-2 gap-3">
                        <x-ui.select label="Property" name="property_type_id" required :options="$propertyTypes" wire:model="property_type_id" />
                        <x-ui.select label="Facing" name="facing_id" optional placeholder="Any" :options="$facings" wire:model="facing_id" />
                        <x-ui.input label="Saleable area from" name="saleable_min_sqft" required inputmode="numeric" suffix="sq ft" wire:model.live.blur="saleable_min_sqft" placeholder="960" autocomplete="off" />
                        <x-ui.input label="Saleable area to" name="saleable_max_sqft" optional inputmode="numeric" suffix="sq ft" wire:model.live.blur="saleable_max_sqft" placeholder="1033" autocomplete="off" />
                        <x-ui.input label="Carpet area from" name="carpet_min_sqft" required inputmode="numeric" suffix="sq ft" wire:model.live.blur="carpet_min_sqft" placeholder="760" autocomplete="off" />
                        <x-ui.input label="Carpet area to" name="carpet_max_sqft" optional inputmode="numeric" suffix="sq ft" wire:model.live.blur="carpet_max_sqft" placeholder="818" autocomplete="off" />
                        <x-ui.input label="Rate per saleable sq ft" name="rate_per_saleable_sqft" required inputmode="decimal" prefix="₹" wire:model.live.blur="rate_per_saleable_sqft" placeholder="4500" autocomplete="off" />
                        <x-ui.input label="Units of this type" name="planned_units" optional inputmode="numeric" wire:model.live.blur="planned_units" autocomplete="off" />
                    </div>
                    <div aria-live="polite">@if ($preview)<x-ui.banner type="success"><b class="num">{{ $preview }}</b><br>Before GST, registration and other charges</x-ui.banner>@endif</div>
                    <div class="flex gap-2.5">
                        @if ($project->configurations->isNotEmpty())<x-ui.button variant="secondary" wire:click="$set('typeOpen', false)">Cancel</x-ui.button>@endif
                        <x-ui.button type="submit" loading="saveType">Save unit type</x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        @else
            <x-ui.button variant="secondary" icon="plus" class="self-start" wire:click="newType">Add another unit type</x-ui.button>
        @endif
        <div class="flex gap-2.5">
            <x-ui.button size="lg" variant="secondary" class="flex-1" wire:click="go(1)">Back</x-ui.button>
            <x-ui.button size="lg" class="flex-1" wire:click="go(3)">Next: Units</x-ui.button>
        </div>
    @elseif ($step === 3)
        @if ($project->configurations->isEmpty())
            <x-ui.card as="div"><x-ui.empty-state title="Add a unit type first" icon="building">Units take their size and price from a unit type.<x-slot:action><x-ui.button wire:click="go(2)">Add a unit type</x-ui.button></x-slot:action></x-ui.empty-state></x-ui.card>
        @else
            <p class="num text-sm text-muted">{{ $project->units_count }} {{ $project->units_count === 1 ? 'unit' : 'units' }} so far. Units already sold are entered as bookings, not here.</p>
            <x-ui.segments label="How to add units" name="method" :options="['generate' => 'Generate', 'excel' => 'Excel', 'one' => 'One by one']" wire:model.live="method" />
            <x-ui.card as="div">
                @if ($method === 'generate')
                    <form wire:submit="generate" data-guard novalidate class="flex flex-col gap-4">
                        <x-ui.error-summary :show="$showErrorSummary" :$labels />
                        <x-ui.input label="Towers" name="towers" optional wire:model.live.blur="towers" placeholder="A, B" hint="Separate names with commas. Leave empty for a single building." autocomplete="off" />
                        <div class="grid grid-cols-2 gap-3">
                            <x-ui.input label="Floors" name="floors" required inputmode="numeric" wire:model.live.blur="floors" placeholder="6" autocomplete="off" />
                            <x-ui.input label="Flats per floor" name="flats" required inputmode="numeric" wire:model.live.blur="flats" placeholder="6" autocomplete="off" />
                        </div>
                        @if ($positions)
                            <fieldset><legend class="mb-2 text-[13px] font-semibold">Unit type of each flat on a floor</legend>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    @foreach ($positions as $position => $typeId)<x-ui.select wire:key="position-{{ $position }}" :label="'Flat '.str_pad($position, 2, '0', STR_PAD_LEFT)" :name="'positions.'.$position" :options="$typeNames" placeholder="Choose" wire:model="positions.{{ $position }}" />@endforeach
                                </div>
                                <p class="mt-2 text-xs text-muted">Each unit starts with the smallest size of its type. Change single units on the project page.</p>
                            </fieldset>
                        @endif
                        @if ($example)<p class="num rounded-control bg-sunken px-3.5 py-3 text-sm font-semibold" aria-live="polite">{{ $example }}</p>@endif
                        <x-ui.button type="submit" class="self-start" loading="generate" loading-text="Adding…">Generate units</x-ui.button>
                    </form>
                @elseif ($method === 'excel')
                    <form wire:submit="import" novalidate class="flex flex-col gap-4">
                        <p class="text-sm">Fill in the template with one unit per row. Unit numbers the project already has are skipped.</p>
                        <x-ui.button variant="secondary" icon="arrow-down" class="self-start" :href="route('projects.units.template', $project)">Download template</x-ui.button>
                        <x-ui.file label="Excel file" name="file" required accept=".xlsx,.xls,.csv" wire:model="file" :chosen="$file ? 1 : 0" />
                        @if ($fileErrors)
                            <div role="alert" class="rounded-control border border-danger-line bg-danger-soft px-3.5 py-3 text-[13px] text-danger-ink">
                                <p class="font-bold">Nothing was added. Fix these rows and upload the file again:</p>
                                <ul class="mt-1 max-h-64 list-disc overflow-y-auto pl-5">@foreach ($fileErrors as $error)<li>{{ $error }}</li>@endforeach</ul>
                            </div>
                        @endif
                        <x-ui.button type="submit" class="self-start" loading="import" loading-text="Reading…">Upload units</x-ui.button>
                    </form>
                @else
                    <form wire:submit="addUnit" data-guard novalidate class="flex flex-col gap-4">
                        <x-ui.error-summary :show="$showErrorSummary" :$labels />
                        <x-ui.select label="Unit type" name="unit_configuration_id" required placeholder="Choose" :options="$typeNames" wire:model.live="unit_configuration_id" />
                        <div class="grid grid-cols-2 gap-3">
                            <x-ui.input label="Unit number" name="number" required wire:model="number" placeholder="B504" autocomplete="off" />
                            <x-ui.input label="Tower" name="tower" optional wire:model="tower" placeholder="B" autocomplete="off" />
                            <x-ui.input label="Floor" name="floor" optional inputmode="numeric" wire:model="floor" autocomplete="off" />
                            <x-ui.input label="Saleable area" name="saleable_sqft" required inputmode="numeric" suffix="sq ft" wire:model="saleable_sqft" autocomplete="off" />
                            <x-ui.input label="Carpet area" name="carpet_sqft" required inputmode="numeric" suffix="sq ft" wire:model="carpet_sqft" autocomplete="off" />
                        </div>
                        <x-ui.button type="submit" class="self-start" loading="addUnit">Add unit</x-ui.button>
                    </form>
                @endif
            </x-ui.card>
        @endif
        <div class="flex gap-2.5">
            <x-ui.button size="lg" variant="secondary" class="flex-1" wire:click="go(2)">Back</x-ui.button>
            <x-ui.button size="lg" class="flex-1" wire:click="go(4)">{{ $project->units_count ? 'Next: Review' : 'Skip for now' }}</x-ui.button>
        </div>
    @else
        <x-ui.card title="Details">
            <x-slot:actions><x-ui.button size="sm" variant="secondary" aria-label="Edit details" wire:click="go(1)">Edit</x-ui.button></x-slot:actions>
            <dl class="grid grid-cols-2 gap-3 text-sm">
                @foreach (['Location' => $project->locality?->name, 'Status' => $project->status->label(), 'Possession' => $project->possession_on?->format('m/Y'), 'RERA number' => $project->rera_number, 'Broker commission' => $project->commission_type?->describe((float) $project->commission_value), 'Units' => $project->units_count ? $project->units_count.($project->towers_count ? " in {$project->towers_count} ".Str::plural('tower', $project->towers_count) : '') : null] as $label => $value)
                    <div><dt class="text-xs text-muted">{{ $label }}</dt><dd class="num break-words font-semibold">{{ $value ?: 'Not set' }}</dd></div>
                @endforeach
            </dl>
        </x-ui.card>
        <x-ui.card title="Unit types">
            <x-slot:actions><x-ui.button size="sm" variant="secondary" aria-label="Edit unit types" wire:click="go(2)">Edit</x-ui.button></x-slot:actions>
            <ul class="divide-y divide-line">
                @forelse ($project->configurations as $type)<li class="flex flex-wrap justify-between gap-x-3 py-2.5 text-sm first:pt-0 last:pb-0"><span><b>{{ $type->name() }}</b> <span class="num text-muted">{{ $type->sizeLabel() }}</span></span><span class="num font-semibold">{{ $type->priceLabel() }}</span></li>
                @empty<li class="text-sm text-muted">None yet. The project can still take leads.</li>@endforelse
            </ul>
        </x-ui.card>
        <x-ui.card title="Payment plan for new bookings">
            <x-slot:actions>@unless ($planOpen)<x-ui.button size="sm" variant="secondary" aria-label="Edit payment plan" wire:click="editPlan">Edit</x-ui.button>@endunless</x-slot:actions>
            @if ($planOpen)
                <form wire:submit="savePlan" data-guard novalidate class="flex flex-col gap-3">
                    <x-ui.error-summary :show="$showErrorSummary" />
                    @foreach ($plan as $index => $line)
                        <div wire:key="stage-{{ $index }}" class="grid grid-cols-[1fr_1fr_auto] items-end gap-2 border-b border-line pb-3 sm:grid-cols-[2fr_1fr_1fr_auto]">
                            <x-ui.input label="Stage" :name="'plan.'.$index.'.title'" class="max-sm:col-span-3" wire:model="plan.{{ $index }}.title" autocomplete="off" />
                            <x-ui.input label="Share" suffix="%" inputmode="decimal" :name="'plan.'.$index.'.percent'" wire:model.live.blur="plan.{{ $index }}.percent" autocomplete="off" />
                            <x-ui.input label="Days after booking" inputmode="numeric" :name="'plan.'.$index.'.days'" wire:model="plan.{{ $index }}.days" placeholder="No date" autocomplete="off" />
                            <x-ui.icon-button icon="x" :label="'Remove stage '.($index + 1)" wire:click="removeStage({{ $index }})" />
                        </div>
                    @endforeach
                    <p class="num text-sm font-semibold" aria-live="polite">Total {{ (float) array_sum(array_map(floatval(...), array_column($plan, 'percent'))) }}%</p>
                    <div class="flex flex-wrap gap-2.5"><x-ui.button variant="secondary" icon="plus" wire:click="addStage">Add stage</x-ui.button><x-ui.button variant="secondary" wire:click="$set('planOpen', false)">Cancel</x-ui.button><x-ui.button type="submit" loading="savePlan">Save plan</x-ui.button></div>
                </form>
            @else
                <ul class="divide-y divide-line text-sm">@foreach ($template as $line)<li class="flex justify-between gap-3 py-2"><span>{{ $line['title'] }}</span><span class="num text-right text-muted"><b class="text-ink">{{ (float) $line['percent'] }}%</b> · {{ $line['days'] === null ? 'date set later' : ($line['days'] == 0 ? 'on the day' : "after {$line['days']} days") }}</span></li>@endforeach</ul>
                <p class="mt-3 text-xs text-muted">Copied to each new booking, where it can be changed. Bookings already made keep theirs.</p>
            @endif
        </x-ui.card>
        <div class="flex gap-2.5">
            <x-ui.button size="lg" variant="secondary" class="flex-1" wire:click="go(3)">Back</x-ui.button>
            @if ($project->is_draft)<x-ui.button size="lg" class="flex-1" wire:click="publish" loading="publish">Finish: open for leads</x-ui.button>
            @else<x-ui.button size="lg" class="flex-1" :href="route('projects.show', $project)">Done</x-ui.button>@endif
        </div>
    @endif
</div>

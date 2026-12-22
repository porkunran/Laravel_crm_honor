@php
    $colours = collect(\App\Enums\BadgeColour::cases());
    $tokens = [
        'Surfaces' => ['canvas' => 'bg-canvas', 'surface' => 'bg-surface', 'sunken' => 'bg-sunken', 'line' => 'bg-line', 'control' => 'bg-control'],
        'Text' => ['ink' => 'bg-ink', 'muted' => 'bg-muted'],
        'Brand' => ['brand' => 'bg-brand', 'brand-soft' => 'bg-brand-soft', 'brand-line' => 'bg-brand-line', 'brand-ink' => 'bg-brand-ink'],
        'Status' => ['success' => 'bg-success', 'warning' => 'bg-warning', 'danger' => 'bg-danger', 'info' => 'bg-info', 'violet' => 'bg-violet'],
    ];
    $areas = ['1' => 'Adyar', '2' => 'Perungudi', '3' => 'Sholinganallur', '4' => 'Tambaram', '5' => 'Velachery'];
@endphp
<x-layout.app title="Styleguide">
    <x-layout.page-header title="Styleguide" description="Every shared component, in both themes. The names and numbers here are examples.">
        <div x-data="{ theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light' }" class="flex gap-1 rounded-control border border-line bg-surface p-1" role="group" aria-label="Preview theme">
            @foreach (['light' => ['Light', 'sun'], 'dark' => ['Dark', 'moon']] as $key => [$label, $icon])
                <button type="button" x-on:click="theme = '{{ $key }}'; $dispatch('theme-changed', { theme })" x-bind:aria-pressed="theme === '{{ $key }}'" class="flex min-h-9 items-center gap-2 rounded-lg px-3 text-sm font-semibold aria-pressed:bg-brand-soft aria-pressed:text-brand-ink pointer-coarse:min-h-control"><x-ui.icon :name="$icon" class="size-4" />{{ $label }}</button>
            @endforeach
        </div>
    </x-layout.page-header>

    <x-ui.card title="Colours">
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ($tokens as $group => $items)
                <div>
                    <h3 class="mb-2 text-[13px] font-semibold">{{ $group }}</h3>
                    <ul class="flex flex-wrap gap-3">
                        @foreach ($items as $name => $class)<li class="w-16 text-[11px] text-muted"><span class="{{ $class }} mb-1 block h-10 rounded-lg border border-line"></span>{{ $name }}</li>@endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </x-ui.card>

    <x-ui.card title="Type and money">
        <p class="text-2xl font-bold tracking-tight">Page number 128</p>
        <p class="text-lg font-bold">Page title</p>
        <p class="text-base font-semibold">Section title</p>
        <p class="text-sm">Body text for lists and forms</p>
        <p class="text-xs text-muted">Small supporting text</p>
        <p class="num mt-3 text-sm">{{ \App\Domain\Support\Money::short(4500000) }} · {{ \App\Domain\Support\Money::short(12000000) }} · {{ \App\Domain\Support\Money::full(4500000) }} · {{ \App\Domain\Support\PhoneNumber::display('+919840012345') }}</p>
    </x-ui.card>

    <x-ui.card title="Buttons">
        <div class="flex flex-wrap items-center gap-3">
            <x-ui.button>Primary</x-ui.button>
            <x-ui.button variant="secondary">Secondary</x-ui.button>
            <x-ui.button variant="ghost">Ghost</x-ui.button>
            <x-ui.button variant="danger">Danger</x-ui.button>
            <x-ui.button icon="plus">With icon</x-ui.button>
            <x-ui.button size="sm" variant="secondary">Small</x-ui.button>
            <x-ui.button size="lg">Large</x-ui.button>
            <x-ui.button disabled>Disabled</x-ui.button>
            <x-ui.button disabled><x-ui.spinner /> Saving…</x-ui.button>
            <x-ui.icon-button icon="edit" label="Edit" />
        </div>
    </x-ui.card>

    <x-ui.card title="Form fields">
        <div class="grid gap-5 sm:grid-cols-2">
            <x-ui.input label="Name" name="sg_name" required placeholder="Full name" />
            <x-ui.input label="Mobile" name="sg_mobile" prefix="+91" inputmode="tel" value="98400" error="Enter a 10-digit mobile number" />
            <x-ui.input label="Budget" name="sg_budget" suffix="L" inputmode="decimal" hint="In lakhs, e.g. 45" />
            <x-ui.input label="Locked" name="sg_locked" value="Can't be changed" disabled />
            <x-ui.select label="BHK" name="sg_bhk" placeholder="Choose…" :options="['1' => '1 BHK', '2' => '2 BHK', '3' => '3 BHK']" />
            <x-ui.combobox label="Location" name="sg_location" :options="$areas" placeholder="Search locations…" />
            <x-ui.date-picker label="Follow-up date" name="sg_date" :value="now()->addDay()->toDateString()" />
            <x-ui.toggle label="Gets new leads" name="sg_toggle" hint="Switch off during leave" checked />
            <x-ui.textarea label="Note" name="sg_note" rows="3" optional class="sm:col-span-2" />
        </div>
    </x-ui.card>

    <x-ui.card title="Choices and filters">
        <div class="flex flex-col gap-5">
            <x-ui.chips label="Bedrooms" name="sg_bhk" optional :options="[1 => '1 BHK', 2 => '2 BHK', 3 => '3 BHK', 4 => '4+']" :columns="4" />
            <x-ui.chips label="Next follow-up" name="sg_next" :options="['tomorrow' => ['Tomorrow', '10 am'], 'pick' => ['Pick date', 'dd/mm/yyyy']]" :columns="3" />
            <x-ui.segments label="Calendar view" name="sg_view" :options="['list' => 'Day', 'week' => 'Week', 'month' => 'Month']" />
            <div class="flex flex-wrap gap-2"><x-ui.filter-chip active :count="24">All open</x-ui.filter-chip><x-ui.filter-chip danger :count="3">Overdue</x-ui.filter-chip><x-ui.filter-chip :count="5">New</x-ui.filter-chip></div>
        </div>
    </x-ui.card>

    <x-ui.card title="Badges">
        <div class="flex flex-wrap gap-2">@foreach ($colours as $colour)<x-ui.badge :$colour>{{ $colour->label() }}</x-ui.badge>@endforeach</div>
    </x-ui.card>

    <section aria-labelledby="sg-kpi">
        <h2 id="sg-kpi" class="mb-3 text-base font-semibold">KPI cards</h2>
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <x-ui.kpi-card label="New leads" value="128" href="#sg-kpi" delta="12% vs last week" direction="up" :good="true" />
            <x-ui.kpi-card label="First response" value="18 min" href="#sg-kpi" delta="4 min slower" direction="up" :good="false" />
            <x-ui.kpi-card label="Visits done" value="24" href="#sg-kpi" delta="Same as last week" />
            <x-ui.kpi-card label="Booked value" value="₹1.2 Cr" href="#sg-kpi" />
        </div>
    </section>

    <section aria-labelledby="sg-table">
        <h2 id="sg-table" class="mb-3 text-base font-semibold">Table</h2>
        <x-ui.table label="Example table" :columns="['Name', 'Stage', 'Budget', '']">
            @foreach ([['Customer A', 'Qualified', 4500000], ['Customer B', 'Visit done', 12000000]] as [$name, $stage, $budget])
                <tr><td class="font-semibold">{{ $name }}</td><td><x-ui.badge colour="info">{{ $stage }}</x-ui.badge></td><td class="num">{{ \App\Domain\Support\Money::short($budget) }}</td><td class="text-right"><x-ui.button size="sm" variant="secondary">Open</x-ui.button></td></tr>
            @endforeach
        </x-ui.table>
    </section>

    <section aria-labelledby="sg-banners" class="flex flex-col gap-3">
        <h2 id="sg-banners" class="text-base font-semibold">Banners</h2>
        <x-ui.banner>A customer with this mobile already exists.</x-ui.banner>
        <x-ui.banner type="success">All rows were imported.</x-ui.banner>
        <x-ui.banner type="warning">You were signed out after 30 minutes.<x-slot:action><x-ui.button size="sm" variant="secondary">Sign in again</x-ui.button></x-slot:action></x-ui.banner>
        <x-ui.banner type="danger">The Magicbricks inbox can't be reached.</x-ui.banner>
        <x-ui.banner type="offline">You're offline. Saving is paused.</x-ui.banner>
    </section>

    <x-ui.card title="Snackbars, modal and slide-over">
        <div class="flex flex-wrap gap-3" x-data="{ modal: false, panel: false }">
            <x-ui.button variant="secondary" x-on:click="$dispatch('snackbar', { type: 'success', message: 'Changes saved' })">Success message</x-ui.button>
            <x-ui.button variant="secondary" x-on:click="$dispatch('snackbar', { type: 'warning', message: 'This record no longer exists. Refresh the page.' })">Warning message</x-ui.button>
            <x-ui.button variant="secondary" x-on:click="$dispatch('snackbar', { type: 'error', message: 'Something went wrong on our side.', reference: 'ERR-7F3K2M' })">Error message</x-ui.button>
            <x-ui.button variant="secondary" x-on:click="modal = true">Open modal</x-ui.button>
            <x-ui.button variant="secondary" x-on:click="panel = true">Open slide-over</x-ui.button>

            <x-ui.modal title="Release this unit?" x-model="modal">
                It becomes available to everyone again.
                <x-slot:footer><x-ui.button variant="secondary" x-on:click="open = false">Keep it</x-ui.button><x-ui.button x-on:click="open = false">Release</x-ui.button></x-slot:footer>
            </x-ui.modal>
            <x-ui.slide-over title="Slide-over" x-model="panel">
                <div class="flex flex-1 flex-col gap-4 overflow-y-auto p-5"><x-ui.input label="Name" name="sg_panel_name" /></div>
                <div class="flex gap-2.5 border-t border-line p-4"><x-ui.button size="lg" class="flex-1" x-on:click="close()">Done</x-ui.button></div>
            </x-ui.slide-over>
        </div>
    </x-ui.card>

    <x-ui.card title="Empty state">
        <x-ui.empty-state title="No results">Try fewer filters.<x-slot:action><x-ui.button variant="secondary">Clear filters</x-ui.button></x-slot:action></x-ui.empty-state>
    </x-ui.card>
</x-layout.app>

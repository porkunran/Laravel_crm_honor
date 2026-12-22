@use(App\Domain\Support\PhoneNumber)
<div class="flex flex-col gap-4">
    <x-layout.page-header title="Customers" description="Everyone who ever enquired. Nobody is removed.">
        @if ($customFields->isNotEmpty())<x-ui.button variant="secondary" icon="filter" x-on:click="$wire.filtersOpen = true">Filters @if ($activeFilters)<span class="num rounded-full bg-brand px-1.5 text-[11px] text-on-brand">{{ $activeFilters }}</span><span class="sr-only">applied</span>@endif</x-ui.button>@endif
    </x-layout.page-header>

    <div @class(['grid gap-3', 'sm:grid-cols-[minmax(0,1fr)_14rem]' => $people])>
        <x-ui.input label="Search" name="search" type="search" placeholder="Name, mobile or email" autocomplete="off" wire:model.live.debounce.300ms="search" />
        @if ($people)<x-ui.select label="Owner" name="owner" placeholder="Everyone" :options="$people" wire:model.live="owner" />@endif
    </div>

    <div class="-mx-4 flex gap-2 overflow-x-auto px-4 py-0.5 sm:mx-0 sm:flex-wrap sm:px-0">
        @foreach (\App\Queries\CustomerListQuery::CHIPS as $chip => $label)
            <x-ui.filter-chip wire:key="chip-{{ $chip }}" :active="$show === $chip" :count="$counts[$chip]" wire:click="choose('{{ $chip }}')">{{ $label }}</x-ui.filter-chip>
        @endforeach
    </div>

    @if ($customers->isEmpty())
        <x-ui.card as="div">
            @if ($search !== '' || $show !== 'all' || $owner || $activeFilters)
                <x-ui.empty-state title="No customers match" icon="search">Try part of the name, the last digits of the mobile, or another filter.</x-ui.empty-state>
            @else
                <x-ui.empty-state title="No customers yet" icon="users">A customer is added with their first lead.
                    <x-slot:action><x-ui.button icon="plus" :href="route('leads.create')">Add lead</x-ui.button></x-slot:action></x-ui.empty-state>
            @endif
        </x-ui.card>
    @else
        <ul class="flex flex-col gap-3 md:hidden">
            @foreach ($customers as $customer)
                @php $latest = $customer->leads->first(); @endphp
                <li wire:key="card-{{ $customer->id }}">
                    <a href="{{ route('customers.show', $customer) }}" class="flex items-start gap-3 rounded-card border border-line bg-surface p-3.5 shadow-card hover:border-brand-line">
                        <x-ui.avatar :name="$customer->name" />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-[15px] font-semibold">{{ $customer->name }}</span>
                            <span class="num block truncate text-[13px] text-muted">{{ PhoneNumber::display($customer->primary_phone) }}@if ($customer->email) · {{ $customer->email }}@endif</span>
                            <span class="mt-2 flex flex-wrap items-center gap-1.5">
                                @if ($customer->do_not_contact_at)<x-ui.badge colour="danger">Do not contact</x-ui.badge>@endif
                                @if ($latest)<x-crm.lead-badges :lead="$latest" />@endif
                                <x-ui.badge>{{ $customer->leads->count() }} {{ $customer->leads->count() === 1 ? 'lead' : 'leads' }}</x-ui.badge>
                                @if ($people)<x-ui.badge>{{ $customer->owner->name ?? 'No owner' }}</x-ui.badge>@endif
                            </span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
        <x-ui.table label="Customers" class="hidden md:block" :columns="['Customer', 'Email', 'Latest lead', 'Leads', 'Owner', 'Customer since']">
            @foreach ($customers as $customer)
                @php $latest = $customer->leads->first(); @endphp
                <tr wire:key="row-{{ $customer->id }}" class="relative hover:bg-sunken">
                    <td><a href="{{ route('customers.show', $customer) }}" class="font-semibold after:absolute after:inset-0">{{ $customer->name }}</a><span class="num block text-xs text-muted">{{ PhoneNumber::display($customer->primary_phone) }}</span></td>
                    <td>{{ $customer->email ?: '—' }}</td>
                    <td>@if ($latest)<span class="flex flex-wrap gap-1"><x-crm.lead-badges :lead="$latest" />@if ($customer->do_not_contact_at)<x-ui.badge colour="danger">Do not contact</x-ui.badge>@endif</span><span class="block text-xs text-muted">{{ $latest->projectName() }}</span>@endif</td>
                    <td class="num">{{ $customer->leads->count() }}</td>
                    <td>{{ $customer->owner->name ?? 'No owner' }}</td>
                    <td class="num whitespace-nowrap">{{ $customer->created_at->format('d/m/Y') }}</td>
                </tr>
            @endforeach
        </x-ui.table>
        {{ $customers->links() }}
    @endif

    @if ($customFields->isNotEmpty())
        <x-ui.slide-over title="Filters" id="customer-filters" wire:model="filtersOpen">
            <div class="flex flex-1 flex-col gap-4 overflow-y-auto p-5"><x-crm.custom-filters :fields="$customFields" :$custom /></div>
            <div class="flex gap-2.5 border-t border-line p-4">
                <x-ui.button size="lg" variant="secondary" class="flex-1" wire:click="clearFilters">Clear</x-ui.button>
                <x-ui.button size="lg" class="flex-[2]" x-on:click="close()">Show {{ $customers->total() }} {{ $customers->total() === 1 ? 'customer' : 'customers' }}</x-ui.button>
            </div>
        </x-ui.slide-over>
    @endif
</div>

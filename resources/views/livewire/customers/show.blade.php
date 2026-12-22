<div class="flex flex-col gap-4">
    <x-ui.card as="header" class="flex flex-col gap-4">
        <div class="flex items-center gap-3">
            <x-ui.avatar :name="$customer->name" class="size-12 text-lg" />
            <div class="min-w-0 flex-1">
                <h1 class="truncate text-xl font-bold">{{ $customer->name }}</h1>
                <p class="num break-words text-[13px] text-muted">{{ \App\Domain\Support\PhoneNumber::display($customer->primary_phone) }}@if ($customer->email) · {{ $customer->email }}@endif</p>
                <p class="num text-xs text-muted">Customer since {{ $customer->created_at->format('d/m/Y') }} · looked after by {{ $customer->owner->name ?? 'nobody yet' }}</p>
            </div>
        </div>
        @if ($customer->do_not_contact_at)<x-ui.banner type="danger">Do not contact, since {{ $customer->do_not_contact_at->format('d/m/Y') }}.</x-ui.banner>@endif
        <div class="flex flex-wrap gap-2">
            @unless ($customer->do_not_contact_at)<x-ui.button icon="plus" :href="route('leads.create', ['customer' => $customer->id])">New enquiry</x-ui.button>@endunless
            @if ($canEdit)
                <x-ui.button variant="secondary" icon="edit" x-on:click="$dispatch('open-customer-edit', { customer: {{ $customer->id }} })">Edit details</x-ui.button>
                @if ($customer->do_not_contact_at)
                    <x-ui.button variant="secondary" wire:click="setDoNotContact(false)" loading="setDoNotContact">Allow contact again</x-ui.button>
                @else
                    <x-ui.button variant="secondary" x-on:click="$wire.confirmOptOut = true">Do not contact</x-ui.button>
                @endif
            @endif
        </div>
    </x-ui.card>

    <div class="grid items-start gap-4 lg:grid-cols-[24rem_minmax(0,1fr)]">
        <section aria-labelledby="customer-leads" class="flex min-w-0 flex-col gap-3">
            <h2 id="customer-leads" class="num text-base font-semibold">Leads · {{ $customer->leads->count() }}</h2>
            @forelse ($customer->leads as $lead)<x-crm.lead-card wire:key="lead-{{ $lead->id }}" :$lead show-owner />@empty<p class="text-sm text-muted">No leads yet.</p>@endforelse
        </section>
        <div class="min-w-0 lg:rounded-card lg:border lg:border-line lg:bg-surface lg:p-5 lg:shadow-card">
            <h2 class="mb-3 text-base font-semibold">History</h2>
            <livewire:leads.timeline :customer-id="$customer->id" wire:key="timeline-{{ $customer->id }}" />
        </div>
    </div>

    @if ($canEdit)
        <livewire:customers.edit-sheet />
        <x-ui.modal title="Stop contacting this customer?" wire:model="confirmOptOut">
            Their open leads close as Lost, "Opted out", and they leave project matching. Their history is kept.
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">Cancel</x-ui.button>
                <x-ui.button variant="danger" x-on:click="$wire.setDoNotContact(true)">Do not contact</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>

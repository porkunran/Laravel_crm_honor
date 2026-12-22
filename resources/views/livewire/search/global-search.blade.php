<div x-data="{ open: false, show() { this.open = true; this.$nextTick(() => this.$refs.term.focus()) } }" x-on:open-search.window="show()" x-on:keydown.escape.window="open = false">
    <button type="button" x-on:click="show()" class="flex whitespace-nowrap size-control items-center justify-center rounded-control hover:bg-sunken sm:w-72 sm:justify-start lg:w-80 sm:gap-2.5 sm:border sm:border-line sm:bg-surface sm:px-3 sm:text-muted">
        <x-ui.icon name="search" class="sm:size-4.5" /><span class="text-sm max-sm:sr-only">Search<span class="max-sm:hidden"> name, mobile, lead ID</span></span><kbd class="ml-auto hidden font-sans text-xs lg:inline">Ctrl K</kbd>
    </button>
    <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-start justify-center sm:p-4 sm:pt-[12vh]" role="dialog" aria-modal="true" aria-label="Search">
        <div x-on:click="open = false" class="absolute inset-0 bg-black/50"></div>
        <div x-trap.noscroll="open" class="relative flex max-h-dvh w-full flex-col bg-surface shadow-pop sm:max-h-[70vh] sm:max-w-xl sm:rounded-card">
            <div class="flex items-center gap-2 border-b border-line py-2 pl-4 pr-2">
                <x-ui.icon name="search" class="text-muted" />
                <input x-ref="term" type="search" wire:model.live.debounce.300ms="term" aria-label="Search by name, mobile, email or lead ID" placeholder="Name, mobile, email or lead ID" autocomplete="off" class="h-control min-w-0 flex-1 bg-transparent text-base outline-none">
                <x-ui.icon-button icon="x" label="Close search" x-on:click="open = false" />
            </div>
            <div class="overflow-y-auto p-2" aria-live="polite">
                @foreach ($leads as $lead)
                    <a wire:key="found-lead-{{ $lead->id }}" href="{{ route('leads.show', $lead) }}" class="flex min-h-control items-center gap-3 rounded-control px-2 py-2 hover:bg-sunken"><x-ui.avatar :name="$lead->customer->name" /><span class="flex-1"><span class="block text-sm font-semibold">{{ $lead->customer->name }}</span><span class="num block text-xs text-muted">{{ $lead->code }} · {{ $lead->projectName() }}</span></span><x-ui.badge :colour="$lead->stage->colour">{{ $lead->stage->label }}</x-ui.badge></a>
                @endforeach
                @foreach ($customers as $customer)
                    @php $latest = $customer->leads->first(); @endphp
                    <a wire:key="found-{{ $customer->id }}" href="{{ $customer->leads->count() === 1 ? route('leads.show', $latest) : route('customers.show', $customer) }}" class="flex min-h-control items-center gap-3 rounded-control px-2 py-2 hover:bg-sunken"><x-ui.avatar :name="$customer->name" /><span class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold">{{ $customer->name }}</span><span class="num block truncate text-xs text-muted">{{ \App\Domain\Support\PhoneNumber::display($customer->primary_phone) }}@if ($latest) · {{ $customer->leads->count() > 1 ? $customer->leads->count().' leads' : $latest->projectName() }}@endif</span></span>@if ($latest)<x-ui.badge :colour="$latest->stage->colour">{{ $latest->stage->label }}</x-ui.badge>@endif</a>
                @endforeach
                @if (! $ready)<p class="px-3 py-6 text-center text-sm text-muted">Type at least 2 letters or digits.</p>
                @elseif ($leads->isEmpty() && $customers->isEmpty())<p class="px-3 py-6 text-center text-sm text-muted">Nobody found. Try part of the name or the last digits of the mobile.</p>@endif
            </div>
        </div>
    </div>
</div>

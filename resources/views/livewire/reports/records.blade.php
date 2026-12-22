@use(App\Domain\Support\PhoneNumber)
<div class="flex flex-col gap-4">
    <x-layout.page-header :title="$request->measure->label()" :description="implode(' · ', [$request->period->label(), ...$about])">
        <x-ui.button variant="secondary" icon="chevron-left" x-data x-on:click="history.length > 1 ? history.back() : window.location = '{{ route('reports') }}'">Back</x-ui.button>
        @if ($exportUrl && $page->total())<x-ui.button variant="secondary" icon="download" :href="$exportUrl">CSV</x-ui.button>@endif
    </x-layout.page-header>
    <p class="num text-sm"><b>{{ number_format($page->total()) }}</b> in this list @if ($value)· <b>{{ $value }}</b> in total @endif</p>

    @if ($rows->isEmpty())
        <x-ui.card as="div"><x-ui.empty-state title="Nothing in this list" icon="search">There are no records for these dates and filters.</x-ui.empty-state></x-ui.card>
    @else
        <ul class="flex flex-col gap-2 md:hidden">
            @foreach ($rows as $index => $row)
                <li wire:key="card-{{ $page->currentPage() }}-{{ $index }}" class="relative rounded-card border border-line bg-surface p-3.5 shadow-card">
                    <p class="flex justify-between gap-2">@if ($row['url'])<a href="{{ $row['url'] }}" class="min-w-0 truncate font-semibold after:absolute after:inset-0">{{ $row['customer'] }}</a>@else<span class="min-w-0 truncate font-semibold">{{ $row['customer'] }}</span>@endif<span class="num shrink-0 text-xs text-muted">{{ $row['at']?->format('d/m/Y') }}</span></p>
                    <p class="text-[13px] text-muted">{{ $row['project'] }} · {{ $row['source'] }} · {{ $row['person'] }}</p>
                    <p class="num mt-1 text-[13px]">{{ $row['detail'] }}</p>
                </li>
            @endforeach
        </ul>
        <x-ui.table :label="$request->measure->label()" class="hidden md:block" :columns="[$request->measure->dateLabel(), 'Customer', 'Project', 'Source', 'Executive', 'Details']">
            @foreach ($rows as $index => $row)
                <tr wire:key="row-{{ $page->currentPage() }}-{{ $index }}" class="relative hover:bg-sunken">
                    <td class="num whitespace-nowrap">{{ $row['at']?->format('d/m/Y') }}</td>
                    <td>@if ($row['url'])<a href="{{ $row['url'] }}" class="font-semibold after:absolute after:inset-0">{{ $row['customer'] }}</a>@else<span class="font-semibold">{{ $row['customer'] }}</span>@endif<span class="num block text-xs text-muted">{{ $row['lead']->code }} · {{ PhoneNumber::display($row['phone']) }}</span></td>
                    <td>{{ $row['project'] }}</td><td>{{ $row['source'] }}</td><td>{{ $row['person'] }}</td><td class="num">{{ $row['detail'] }}</td>
                </tr>
            @endforeach
        </x-ui.table>
        {{ $page->links() }}
    @endif
</div>

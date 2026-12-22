<div class="flex flex-col gap-5">
    <x-layout.page-header title="Import from Excel" description="Nothing is added until you have checked the preview" />
    <x-crm.import-steps :step="1" :history="$current === \App\Enums\ImportKind::History" />

    <x-ui.card>
        <form wire:submit="upload" novalidate class="flex flex-col gap-4">
            @if (count($kinds) > 1)
                <fieldset class="grid gap-2.5 md:grid-cols-3">
                    <legend class="mb-1.5 text-[13px] font-semibold">What to import</legend>
                    @foreach ($kinds as $value => $kind)
                        <label class="flex cursor-pointer items-start gap-3 rounded-control border border-line p-3.5 has-checked:border-brand has-checked:bg-brand-soft">
                            <input type="radio" name="kind" value="{{ $value }}" wire:model.live="kind" class="mt-0.5 size-5 shrink-0 accent-brand">
                            <span class="text-sm"><b class="block">{{ $kind->label() }}</b><span class="text-xs text-muted">{{ $kind->description() }}</span></span>
                        </label>
                    @endforeach
                </fieldset>
            @endif
            <div class="flex flex-wrap items-center gap-3 rounded-control bg-sunken p-3.5">
                <p class="min-w-48 flex-1 text-sm">@if ($current === \App\Enums\ImportKind::Leads)<b>Start from the template.</b> It has the columns and lists the CRM knows. Your own file works too: only name, mobile and source are needed.@elseif ($current === \App\Enums\ImportKind::History)<b>Your export from the old CRM works as it is.</b> It needs name, mobile, enquiry date, status and source. You match its columns and status names in the next steps.@else<b>Start from the template.</b> It has three sheets: Projects, Unit types and Units. Sheets you don't need can stay empty.@endif</p>
                <x-ui.button size="sm" variant="secondary" icon="download" :href="route('imports.template', $current)">Download template</x-ui.button>
            </div>
            <x-ui.file label="Excel file" name="file" required accept=".xlsx,.csv" hint=".xlsx or .csv, up to 5,000 rows and 10 MB" :chosen="$file ? 1 : 0" wire:model="file" />
            <x-ui.button type="submit" size="lg" class="self-start" loading="upload" loading-text="Reading the file…">Next: match columns</x-ui.button>
        </form>
    </x-ui.card>

    <x-ui.card title="Earlier imports">
        @if ($imports->isEmpty())
            <x-ui.empty-state title="No imports yet" icon="download">Files you import are listed here, with their results.</x-ui.empty-state>
        @else
            <ul class="divide-y divide-line">
                @foreach ($imports as $import)
                    <li wire:key="import-{{ $import->id }}" class="relative flex flex-wrap items-center gap-x-4 gap-y-1 py-3 hover:bg-sunken">
                        <div class="min-w-0 flex-1 basis-60"><a href="{{ route('imports.show', $import) }}" class="block truncate text-sm font-semibold after:absolute after:inset-0">{{ $import->original_name }}</a>
                            <p class="num text-xs text-muted">{{ $import->kind->label() }} · {{ $import->user->name }} · {{ $import->created_at->format('d/m/Y, g:i a') }}</p></div>
                        @if ($import->rows_count)<p class="num text-xs text-muted">{{ $import->done_count }} of {{ $import->rows_count }} rows in{{ $import->error_count ? ", {$import->error_count} with errors" : "" }}</p>@endif
                        <x-ui.badge :colour="$import->status->colour()">{{ $import->status->label() }}</x-ui.badge>
                    </li>
                @endforeach
            </ul>
            {{ $imports->links() }}
        @endif
    </x-ui.card>
</div>

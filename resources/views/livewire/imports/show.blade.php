@use(App\Enums\{DuplicateChoice, ImportKind, ImportRowStatus, ImportStatus})
@php
    $isLeads = $import->kind === ImportKind::Leads;
    $isHistory = $import->kind === ImportKind::History;
    $ready = $counts['ready'] ?? 0;
    $errorCount = ($counts['error'] ?? 0) + ($counts['failed'] ?? 0);
    $done = $total - $ready - ($counts['error'] ?? 0);
@endphp
<div class="flex flex-col gap-5" @if ($import->status === ImportStatus::Running) wire:poll.30s @endif>
    <x-layout.page-header :title="$import->original_name" :description="$import->kind->label().' · uploaded by '.$import->user->name.' on '.$import->created_at->format('d/m/Y, g:i a')">
        <x-ui.button variant="secondary" icon="chevron-left" :href="route('imports', ['kind' => $import->kind->value])">All imports</x-ui.button>
    </x-layout.page-header>
    <x-crm.import-steps :$step :history="$isHistory" />

    @if ($step === 2)
        <form wire:submit="check" data-guard novalidate class="flex flex-col gap-5">
            <x-ui.error-summary :show="$showErrorSummary" :labels="collect($sheets)->flatMap(fn ($sheet, $key) => collect($sheet['columns'])->mapWithKeys(fn ($column, $field) => ['mapping.'.$key.'.'.$field => $column['label']]))->all()" />
            <p class="text-sm text-muted">Choose which column of your file goes into each CRM field. Your choice is kept for the next file with the same headings.</p>
            @foreach ($sheets as $key => $sheet)
                @continue (! isset($columns[$key]))
                @php $headings = collect($columns[$key]['headings'])->map(fn ($heading, $index) => \Illuminate\Support\Str::limit(($heading !== '' ? $heading : 'Column '.($index + 1)).(($example = $columns[$key]['example'][$index] ?? '') !== '' ? " (such as {$example})" : ''), 70))->all(); @endphp
                <x-ui.card :title="count($columns) > 1 ? $sheet['title'] : null" wire:key="sheet-{{ $key }}">
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach ($sheet['columns'] as $field => $column)
                            <x-ui.select wire:key="map-{{ $key }}-{{ $field }}" :label="$column['label']" name="mapping.{{ $key }}.{{ $field }}" :required="$column['required']" placeholder="Not in my file" :options="$headings" wire:model="mapping.{{ $key }}.{{ $field }}" />
                        @endforeach
                    </div>
                </x-ui.card>
            @endforeach
            <x-ui.button type="submit" size="lg" class="self-start" loading="check" loading-text="Checking the rows…">{{ $isHistory ? 'Next: match old names' : 'Next: check the rows' }}</x-ui.button>
        </form>
    @elseif ($step === 'names')
        @php
            $fieldNames = [];
            foreach ($toDecide as $list => $entries) {
                foreach ($entries as $index => $entry) {
                    foreach ($list === 'status' ? ['stage', 'call_status', 'reason'] : ['to'] as $part) {
                        $fieldNames["choices.{$list}.{$index}.{$part}"] = $entry['name'] !== '' ? $entry['name'] : 'Empty';
                    }
                }
            }
        @endphp
        <form wire:submit="match" data-guard novalidate class="flex flex-col gap-5">
            <x-ui.error-summary :show="$showErrorSummary" :labels="$fieldNames" />
            <p class="text-sm text-muted">Say what each name of your old CRM is here. Where we could guess, it is filled in: please check it. Your choices are kept for the next file, and the old names stay on each lead's timeline.</p>
            @foreach (\App\Domain\Imports\OldNames::LISTS as $list => $title)
                @continue (! isset($toDecide[$list]))
                <x-ui.card :$title wire:key="names-{{ $list }}">
                    @if ($list === 'owner')<p class="mb-4 text-xs text-muted">People who left keep their closed leads. Their open leads come in without an owner, so a manager can give them to someone.</p>@endif
                    @if ($list === 'status')
                        <ul class="-my-4 divide-y divide-line">
                            @foreach ($toDecide[$list] as $index => $entry)
                                @php $meaning = $names['meanings'][(int) ($choices[$list][$index]['stage'] ?? 0)] ?? null; @endphp
                                <li wire:key="status-{{ $index }}" class="grid items-start gap-x-4 gap-y-3 py-4 md:grid-cols-3">
                                    <p class="min-w-0 text-sm md:pt-7"><b class="break-words">{{ $entry['name'] !== '' ? $entry['name'] : 'Empty' }}</b> <span class="num block text-xs text-muted">{{ $entry['rows'] }} {{ $entry['rows'] === 1 ? 'row' : 'rows' }}</span></p>
                                    <x-ui.select label="Stage" name="choices.status.{{ $index }}.stage" required placeholder="Choose a stage" :options="$names['options']['stage']" wire:model.live="choices.status.{{ $index }}.stage" />
                                    @if ($meaning === 'open')
                                        <x-ui.select wire:key="call-{{ $index }}" label="Call status" name="choices.status.{{ $index }}.call_status" placeholder="None" :options="$names['options']['call_status']" wire:model="choices.status.{{ $index }}.call_status" />
                                    @elseif ($meaning === 'lost_reason' || $meaning === 'disqualify_reason')
                                        <x-ui.select wire:key="{{ $meaning }}-{{ $index }}" :label="$meaning === 'lost_reason' ? 'Reason, if the row has none' : 'Reason'" name="choices.status.{{ $index }}.reason" required placeholder="Choose a reason" :options="$names['options'][$meaning]" wire:model="choices.status.{{ $index }}.reason" />
                                    @elseif ($meaning === 'won')
                                        <p wire:key="won-{{ $index }}" class="text-xs text-muted md:pt-7">Counts as Won in reports. The unit and price are not in the file, so no booking is made.</p>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <div class="grid gap-4 sm:grid-cols-2">
                            @foreach ($toDecide[$list] as $index => $entry)
                                <x-ui.select wire:key="name-{{ $list }}-{{ $index }}" :label="($entry['name'] !== '' ? \Illuminate\Support\Str::limit($entry['name'], 60) : 'Empty').' ('.$entry['rows'].($entry['rows'] === 1 ? ' row)' : ' rows)')" name="choices.{{ $list }}.{{ $index }}.to" required placeholder="Choose what this is here" :options="$names['options'][$list]" wire:model="choices.{{ $list }}.{{ $index }}.to" />
                            @endforeach
                        </div>
                    @endif
                </x-ui.card>
            @endforeach
            <div class="flex flex-wrap gap-2.5">
                <x-ui.button size="lg" variant="secondary" wire:click="backToColumns" loading="backToColumns" loading-text="Opening…">Back to columns</x-ui.button>
                <x-ui.button type="submit" size="lg" loading="match" loading-text="Checking the rows…">Next: check the rows</x-ui.button>
            </div>
        </form>
    @else
        @if ($import->status === ImportStatus::Running)
            <x-ui.card>
                <p class="mb-2 text-sm font-semibold" role="status"><span class="num">{{ $done }} of {{ $done + $ready }}</span> rows done</p>
                <progress class="h-2 w-full accent-brand" max="{{ max(1, $done + $ready) }}" value="{{ $done }}">{{ $done }}</progress>
                <p class="mt-2 text-xs text-muted">It runs in the background, a part every minute. You can leave this page; an alert tells you when it is finished.</p>
            </x-ui.card>
        @elseif ($import->status === ImportStatus::Failed)
            <x-ui.banner type="danger">{{ $import->problem }}
                @if ($mayUpdate)<x-slot:action><x-ui.button size="sm" wire:click="continue" loading="continue">Continue</x-ui.button></x-slot:action> @endif</x-ui.banner>
        @elseif ($import->status === ImportStatus::Undone)
            <x-ui.banner>This import was undone on {{ $import->undone_at->format('d/m/Y, g:i a') }}. {{ ($counts['kept'] ?? 0) ? 'Rows somebody had already worked on were kept; they are listed below.' : 'Everything it added was removed.' }}</x-ui.banner>
        @elseif ($import->status === ImportStatus::Done)
            <x-ui.banner type="success"><b>Import finished.</b> {{ $counts['imported'] ?? 0 }} imported, {{ $counts['updated'] ?? 0 }} updated, {{ $counts['skipped'] ?? 0 }} skipped, {{ $errorCount }} with errors.
                @if ($mayUndo)<x-slot:action><x-ui.button size="sm" variant="secondary" wire:click="undo" loading="undo" loading-text="Undoing…" wire:confirm="Undo this import? What it added is removed, except anything somebody has worked on since.">Undo</x-ui.button></x-slot:action> @endif</x-ui.banner>
        @elseif ($errorCount)
            <x-ui.banner type="warning"><b>{{ $errorCount }} {{ $errorCount === 1 ? 'row needs' : 'rows need' }} fixing.</b> Fix rows here, or import the rest now and download the error rows to correct in Excel.</x-ui.banner>
        @endif

        <div class="flex flex-wrap items-center gap-2">
            <x-ui.filter-chip :active="$show === ''" :count="$total" wire:click="choose('')">All rows</x-ui.filter-chip>
            @foreach (ImportRowStatus::cases() as $status)
                @if ($counts[$status->value] ?? 0)<x-ui.filter-chip wire:key="chip-{{ $status->value }}" :active="$show === $status->value" :count="$counts[$status->value]" :danger="in_array($status, [ImportRowStatus::Error, ImportRowStatus::Failed], true)" wire:click="choose('{{ $status->value }}')">{{ $status->label() }}</x-ui.filter-chip>@endif
            @endforeach
            @if ($existing)<x-ui.filter-chip :active="$show === 'existing'" :count="$existing" wire:click="choose('existing')">Already in the CRM</x-ui.filter-chip>@endif
            @if ($errorCount)<x-ui.button size="sm" variant="ghost" icon="download" :href="route('imports.errors', $import)" class="ml-auto">Download error rows</x-ui.button>@endif
        </div>

        @if ($rows->isEmpty())
            <x-ui.card as="div"><x-ui.empty-state title="No rows here" icon="check">Choose another filter above.</x-ui.empty-state></x-ui.card>
        @else
            <ul class="flex flex-col divide-y divide-line rounded-card border border-line bg-surface shadow-card" aria-label="Rows">
                @foreach ($rows as $item)
                    @php
                        $fields = $sheets[$item->sheet]['columns'];
                        $filled = collect($fields)->map(fn ($column, $field) => $item->data[$field] ?? '')->filter(fn ($value) => $value !== '');
                        $colour = ['ready' => 'success', 'imported' => 'success', 'updated' => 'info', 'error' => 'danger', 'failed' => 'danger', 'kept' => 'warning'][$item->status->value] ?? 'neutral';
                    @endphp
                    <li wire:key="row-{{ $item->id }}" class="flex flex-col gap-2 p-4">
                        <div class="flex flex-wrap items-start gap-x-3 gap-y-1">
                            <span class="num w-16 shrink-0 text-xs text-muted">{{ count($sheets) > 1 ? $sheets[$item->sheet]['title'].' ' : 'Row ' }}{{ $item->row_number }}</span>
                            <p class="min-w-0 flex-1 basis-56 break-words text-sm">@foreach ($filled as $field => $value)<span class="sr-only">{{ $fields[$field]['label'] }}: </span><span @class(['font-semibold' => $loop->first, 'text-danger-ink underline decoration-dotted' => collect($item->problems)->contains('field', $field)])>{{ \Illuminate\Support\Str::limit($value, 60) }}</span>@unless ($loop->last) · @endunless @endforeach</p>
                            @if ($item->is_existing && $item->status === ImportRowStatus::Ready)<x-ui.badge colour="warning">Already in the CRM</x-ui.badge>@endif
                            <x-ui.badge :$colour>{{ $item->status->label() }}</x-ui.badge>
                        </div>
                        @if ($item->result)<p class="text-xs text-muted sm:pl-[4.75rem]">@if ($import->kind->isLeads() && $item->record_id && $item->status !== ImportRowStatus::Undone)<a href="{{ route('leads.show', $item->record_id) }}" class="font-semibold text-brand-ink underline underline-offset-2">{{ $item->result }}</a>@else{{ $item->result }}@endif</p>@endif
                        @if ($item->problems)
                            <ul class="flex flex-col gap-1.5 sm:pl-[4.75rem]">
                                @foreach ($item->problems as $index => $problem)
                                    <li class="flex flex-wrap items-center gap-2 text-[13px]"><span class="text-danger-ink"><b>{{ $fields[$problem['field']]['label'] }}:</b> {{ $problem['message'] }}</span>
                                        @if ($import->status === ImportStatus::Preview && $mayUpdate && isset($problem['fix']))<x-ui.button size="sm" variant="secondary" wire:click="applyFix({{ $item->id }}, {{ $index }})">{{ $problem['fix']['label'] }}</x-ui.button>@endif</li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($import->status === ImportStatus::Preview && $mayUpdate && $item->status === ImportRowStatus::Error)<x-ui.button size="sm" variant="ghost" icon="edit" class="self-start sm:ml-[4.25rem]" wire:click="edit({{ $item->id }})" :aria-label="'Edit row '.$item->row_number">Edit row</x-ui.button>@endif
                    </li>
                @endforeach
            </ul>
            {{ $rows->links() }}
        @endif

        @if ($import->status === ImportStatus::Preview && $mayUpdate)
            <x-ui.card>
                <form wire:submit="run" class="flex flex-col gap-4">
                    <x-ui.error-summary :show="$showErrorSummary && ! $rowOpen" :labels="['duplicates' => 'Already in the CRM', 'import' => 'Import', 'review_on' => 'Review day']" />
                    @if ($existing && $isHistory)
                        <p class="text-sm"><b class="num">{{ $existing }}</b> {{ $existing === 1 ? 'row is a lead' : 'rows are leads' }} we already have, with the same customer, project and enquiry date. {{ $existing === 1 ? 'It is' : 'They are' }} skipped.</p>
                    @elseif ($existing)
                        <div class="flex flex-col gap-2">
                            <p class="text-sm"><b class="num">{{ $existing }}</b> {{ $existing === 1 ? 'row is' : 'rows are' }} already in the CRM, or in this file twice. What should happen with {{ $existing === 1 ? 'it' : 'them' }}?</p>
                            @foreach (DuplicateChoice::choices($import->kind) as $value => $label)
                                <label class="flex min-h-control cursor-pointer items-center gap-3 text-sm"><input type="radio" name="duplicates" value="{{ $value }}" wire:model="duplicates" class="size-5 accent-brand">{{ $label }}</label>
                            @endforeach
                        </div>
                    @endif
                    @if ($isHistory)
                        <x-ui.date-picker label="Review old open leads by" name="review_on" required :value="$review_on" :min="today()->toDateString()" :max="today()->addYear()->subDay()->toDateString()" wire:model="review_on" class="max-w-xs" />
                        <p class="text-xs text-muted">Every open lead needs a next action. The ones without a next follow-up from today on get "Review old lead" on this day, without alerts. No timer starts, and nobody gets an alert for these leads. If a customer has two open leads for one project, the newest stays and the older one is added to its timeline.</p>
                    @endif
                    @if ($isLeads)
                        <div class="flex flex-col gap-1.5" x-data>
                            <label class="flex min-h-control cursor-pointer items-center gap-3 text-sm font-semibold"><input type="checkbox" name="starts_timer" wire:model="starts_timer" class="size-5 shrink-0 accent-brand">These are new enquiries — start the first-call timer</label>
                            <p class="text-xs text-muted" x-show="! $wire.starts_timer">Off: each executive gets one alert for the whole file, and no first-response clock runs.</p>
                            <p class="text-xs text-warning-ink" x-show="$wire.starts_timer" x-cloak>On: every row counts as a lead that just came in. Executives get an alert and an email for each, and late ones go to the manager.</p>
                        </div>
                    @endif
                    <div class="flex flex-wrap gap-2.5">
                        <x-ui.button size="lg" variant="secondary" wire:click="rematch" loading="rematch" loading-text="Opening…">Back to columns</x-ui.button>
                        @if ($ready)<x-ui.button type="submit" size="lg" loading="run" loading-text="Starting…">Import {{ $ready }} {{ $ready === 1 ? 'row' : 'rows' }}</x-ui.button>@endif
                    </div>
                </form>
            </x-ui.card>
        @endif
    @endif

    <x-ui.slide-over :title="$row ? 'Edit row '.$row->row_number : 'Edit row'" id="import-row" wire:model="rowOpen">
        @if ($row)
            <x-crm.sheet-form save="Save and check again" busy="Checking…">
                @foreach ($sheets[$row->sheet]['columns'] as $field => $column)
                    <x-ui.input wire:key="cell-{{ $field }}" :label="$column['label']" name="cells.{{ $field }}" :required="$column['required']" autocomplete="off" wire:model="cells.{{ $field }}" :error="collect($row->problems)->firstWhere('field', $field)['message'] ?? null" />
                @endforeach
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>

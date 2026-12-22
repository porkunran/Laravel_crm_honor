<div class="flex flex-col gap-5">
    <x-layout.page-header title="Audit log" description="Who changed what, and when. Entries can't be edited or deleted." />

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.select label="Area" name="area" placeholder="All areas" :options="\App\Livewire\Settings\AuditLog::AREAS" wire:model.live="area" />
        <x-ui.combobox label="Person" name="person" :options="$people" :value="$person" placeholder="Everyone" x-on:change.stop wire:model.live="person" />
        <x-ui.date-picker label="From" name="from" :value="$from ?: null" wire:model.live="from" />
        <x-ui.date-picker label="To" name="to" :value="$to ?: null" wire:model.live="to" />
    </div>

    @if ($entries->isEmpty())
        <x-ui.card as="div"><x-ui.empty-state title="Nothing recorded for these filters" icon="history">Try a wider date range or another area.</x-ui.empty-state></x-ui.card>
    @else
        <ul class="divide-y divide-line rounded-card border border-line bg-surface shadow-card">
            @foreach ($entries as $entry)
                @php
                    $properties = $entry->properties?->all() ?? [];
                    $new = $properties['attributes'] ?? [];
                    $old = $properties['old'] ?? [];
                    $subject = $entry->subject ? ($entry->subject->name ?? $entry->subject->label ?? null) : null;
                    $text = ['created' => 'Added', 'updated' => 'Changed', 'deleted' => 'Deleted'][$entry->description] ?? $entry->description;
                    $show = fn (mixed $value) => match (true) { $value === null, $value === '', $value === [] => 'empty', is_bool($value) => $value ? 'yes' : 'no', is_array($value) => implode(', ', $value), default => (string) $value };
                @endphp
                <li wire:key="entry-{{ $entry->id }}" class="flex flex-col gap-1 px-4 py-3 text-sm">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <x-ui.badge>{{ \App\Livewire\Settings\AuditLog::AREAS[$entry->log_name] ?? $entry->log_name }}</x-ui.badge>
                        <span class="font-semibold">{{ $text }}@if ($subject && ! str_contains($text, $subject) && ! $entry->subject->is($entry->causer)): {{ $subject }}@endif</span>
                        <span class="num ml-auto text-xs text-muted">{{ $entry->created_at->format('d/m/Y, g:i a') }}</span>
                    </div>
                    @foreach ($new as $field => $value)
                        <p class="break-words text-[13px]"><span class="text-muted">{{ \App\Livewire\Settings\AuditLog::FIELDS[$field] ?? \Illuminate\Support\Str::ucfirst($field) }}:</span>
                            @if (array_key_exists($field, $old))<span class="text-muted line-through">{{ $show($old[$field]) }}</span> <span aria-hidden="true">→</span><span class="sr-only">changed to</span>@endif
                            {{ $show($value) }}</p>
                    @endforeach
                    @isset($properties['email'])<p class="text-[13px]"><span class="text-muted">Email:</span> {{ $properties['email'] }}</p>@endisset
                    <p class="num text-xs text-muted">{{ $entry->causer->name ?? 'System' }}{{ $entry->ip ? ' · '.$entry->ip : '' }}</p>
                </li>
            @endforeach
        </ul>
        {{ $entries->links() }}
    @endif
</div>

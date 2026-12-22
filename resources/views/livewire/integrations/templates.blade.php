<div>
    <x-ui.card title="WhatsApp templates">
        <x-slot:actions><x-ui.button size="sm" variant="secondary" wire:click="refresh" loading="refresh" loading-text="Refreshing…">Refresh from Meta</x-ui.button></x-slot:actions>
        @if ($templates->isEmpty())
            <x-ui.empty-state title="No templates yet" icon="whatsapp">Create them in WhatsApp Manager. Once Meta approves them, refresh here.</x-ui.empty-state>
        @else
            <ul class="divide-y divide-line">
                @foreach ($templates as $item)
                    <li wire:key="template-{{ $item->id }}" class="flex flex-wrap items-center gap-x-3 gap-y-2 py-3">
                        <div class="min-w-0 flex-1 basis-52"><p class="truncate text-sm font-semibold">{{ $item->label() }}</p><p class="line-clamp-2 text-xs text-muted">{{ $item->body }}</p></div>
                        <x-ui.badge :colour="$item->isReady() ? 'success' : ($item->status === 'APPROVED' ? 'neutral' : 'warning')">{{ $item->status === 'APPROVED' ? ($item->purpose?->label() ?? 'Not used') : 'Not approved' }}</x-ui.badge>
                        <x-ui.button size="sm" variant="secondary" wire:click="edit({{ $item->id }})" :aria-label="'Edit '.$item->label()">Edit</x-ui.button>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>

    <x-ui.slide-over :title="$template?->label() ?? 'Template'" id="wa-template" wire:model="open">
        @if ($template)
            <x-crm.sheet-form :labels="['purpose' => 'Used for'] + collect($variables)->mapWithKeys(fn ($value, $index) => ['variables.'.$index => 'Blank '.($index + 1)])->all()" :show="$showErrorSummary">
                <p class="whitespace-pre-line rounded-control bg-sunken p-3 text-sm">{{ $template->body }}</p>
                <x-ui.select label="Used for" name="purpose" placeholder="Not used" :options="$purposes" wire:model.live="purpose" />
                @if ($choices)
                    @foreach ($variables as $index => $value)
                        <x-ui.select wire:key="variable-{{ $template->id }}-{{ $purpose }}-{{ $index }}" :label="'Blank '.($index + 1)" name="variables.{{ $index }}" required placeholder="Choose what goes here" :options="$choices" wire:model="variables.{{ $index }}" />
                    @endforeach
                @endif
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>

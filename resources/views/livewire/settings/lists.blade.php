<div class="flex flex-col gap-5">
    <x-layout.page-header title="Lists" description="The choices people see in forms and filters">
        @if ($canAdd)<x-ui.button icon="plus" wire:click="create">Add option</x-ui.button>@endif
    </x-layout.page-header>

    <div class="grid gap-5 md:grid-cols-[13rem_minmax(0,1fr)]">
        <div class="md:hidden">
            <x-ui.select label="List" name="group" :value="$group->key" :options="$groups->pluck('name', 'key')->all()" x-on:change="window.location = '{{ route('settings.lists') }}/' + $el.value" />
        </div>
        <nav aria-label="Lists" class="hidden flex-col gap-1 md:flex">
            @foreach ($groups as $item)
                <a href="{{ route('settings.lists', $item) }}" @if ($item->is($group)) aria-current="page" @endif class="flex min-h-control items-center rounded-control px-3 text-sm hover:bg-sunken aria-[current=page]:bg-brand-soft aria-[current=page]:font-semibold aria-[current=page]:text-brand-ink">{{ $item->name }}</a>
            @endforeach
        </nav>

        <section aria-labelledby="list-title" class="flex min-w-0 flex-col gap-3">
            <div>
                <h2 id="list-title" class="text-base font-semibold">{{ $group->name }}</h2>
                @unless ($canAdd)<p class="text-xs text-muted">The CRM acts on each of these, so you can rename them and change their colour and order, but not add more.</p>@endunless
            </div>
            <ul class="divide-y divide-line rounded-card border border-line bg-surface shadow-card">
                @foreach ($options as $option)
                    <li wire:key="option-{{ $option->id }}" class="flex flex-wrap items-center gap-x-2 gap-y-1 px-3 py-2 sm:px-4">
                        <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                            @if ($option->colour)<x-ui.badge :colour="$option->colour">{{ $option->label }}</x-ui.badge>@else<span class="text-sm font-semibold">{{ $option->label }}</span>@endif
                            @if ($option->system_meaning && $option->system_meaning->label() !== $option->label)<span class="text-xs text-muted">Works as {{ $option->system_meaning->label() }}</span>@endif
                            @unless ($option->is_active)<x-ui.badge>Hidden</x-ui.badge>@endunless
                        </div>
                        <div class="flex items-center">
                            <x-ui.icon-button icon="arrow-up" :label="'Move '.$option->label.' up'" wire:click="move({{ $option->id }}, -1)" :disabled="$loop->first" />
                            <x-ui.icon-button icon="arrow-down" :label="'Move '.$option->label.' down'" wire:click="move({{ $option->id }}, 1)" :disabled="$loop->last" />
                            <x-ui.icon-button icon="edit" :label="'Edit '.$option->label" wire:click="edit({{ $option->id }})" />
                            @if ($option->isLocked())
                                <span class="flex size-control items-center justify-center text-muted" title="Needed by the CRM"><x-ui.icon name="lock" class="size-4" /><span class="sr-only">{{ $option->label }} is needed by the CRM and can't be hidden</span></span>
                            @elseif ($option->is_active)
                                <x-ui.icon-button icon="x" :label="'Hide '.$option->label" wire:click="setActive({{ $option->id }}, false)" />
                            @else
                                <x-ui.icon-button icon="check" :label="'Show '.$option->label.' again'" wire:click="setActive({{ $option->id }}, true)" />
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    <x-ui.slide-over :title="$editing ? 'Edit option' : 'Add option'" id="option-form" wire:model="formOpen">
        <form wire:submit="save" data-guard novalidate class="flex min-h-0 flex-1 flex-col">
            <div class="flex flex-1 flex-col gap-4 overflow-y-auto p-5">
                <x-ui.error-summary :show="$showErrorSummary" :labels="\App\Livewire\Settings\Lists::LABELS" />
                <x-ui.input label="Name" name="label" wire:model.live.blur="label" required autocomplete="off" />
                <x-ui.select label="Colour" name="colour" placeholder="No colour" :options="$colours" wire:model.live="colour" optional />
                @if ($group->key === 'stage' && ! $editing?->isLocked())
                    <x-ui.select label="Meaning" name="system_meaning" placeholder="Choose…" :options="$meanings" wire:model.live="system_meaning" required hint="How reports and automatic steps treat leads in this stage" />
                @endif
            </div>
            <div class="flex gap-2.5 border-t border-line p-4">
                <x-ui.button size="lg" variant="secondary" class="flex-1" x-on:click="close()">Cancel</x-ui.button>
                <x-ui.button size="lg" type="submit" class="flex-[2]" loading="save">Save</x-ui.button>
            </div>
        </form>
    </x-ui.slide-over>
</div>

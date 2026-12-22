<div class="flex max-w-2xl flex-col gap-5">
    <x-layout.page-header title="Settings" />
    <form wire:submit="save" data-guard novalidate class="flex flex-col gap-5">
        <x-ui.error-summary :show="$showErrorSummary" :$labels />
        @foreach ($groups as $heading => $definitions)
            <x-ui.card :title="$heading">
                <div @class(['flex flex-col gap-5', 'sm:grid sm:grid-cols-2' => $heading === 'Matching'])>
                    @foreach ($definitions as $key => $definition)
                        @php $field = 'values.'.str_replace('.', '_', $key); $required = in_array('required', $definition['rules'], true); @endphp
                        @if ($definition['type'] === 'choice')
                            <x-ui.select :label="$definition['label']" :name="$field" :hint="$definition['help']" :options="$definition['options']" wire:model="{{ $field }}" :$required />
                        @else
                            <x-ui.input :label="$definition['label']" :name="$field" :hint="$definition['help']" :type="$definition['type'] === 'integer' ? 'number' : 'text'" wire:model.live.blur="{{ $field }}" :$required />
                        @endif
                    @endforeach
                </div>
            </x-ui.card>
        @endforeach
        <x-ui.button type="submit" loading="save" class="self-start">Save settings</x-ui.button>
    </form>
</div>

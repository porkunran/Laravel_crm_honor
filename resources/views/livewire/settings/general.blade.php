<div class="flex max-w-2xl flex-col gap-5">
    <x-layout.page-header title="Settings" />
    <x-ui.card as="div">
        <form wire:submit="save" data-guard novalidate class="flex flex-col gap-5">
            <x-ui.error-summary :show="$showErrorSummary" :$labels />
            @foreach ($definitions as $key => $definition)
                @php $field = 'values.'.str_replace('.', '_', $key); @endphp
                <x-ui.input :label="$definition['label']" :name="$field" :hint="$definition['help']" :type="$definition['type'] === 'integer' ? 'number' : 'text'" wire:model.live.blur="{{ $field }}" :required="in_array('required', $definition['rules'], true)" />
            @endforeach
            <x-ui.button type="submit" loading="save" class="self-start">Save settings</x-ui.button>
        </form>
    </x-ui.card>
</div>

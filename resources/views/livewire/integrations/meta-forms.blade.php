<div>
    <x-ui.card title="Facebook and Instagram forms">
        <x-slot:actions><x-ui.button size="sm" variant="secondary" wire:click="refresh" loading="refresh" loading-text="Refreshing…">Refresh from Meta</x-ui.button></x-slot:actions>
        @if ($forms->isEmpty())
            <x-ui.empty-state title="No forms yet">Forms of your page show here after a refresh, or with their first lead.</x-ui.empty-state>
        @else
            <ul class="divide-y divide-line">
                @foreach ($forms as $item)
                    <li wire:key="form-{{ $item->id }}" class="flex flex-wrap items-center gap-x-3 gap-y-2 py-3">
                        <div class="min-w-0 flex-1 basis-52"><p class="truncate text-sm font-semibold">{{ $item->name }}</p>
                            <p class="num text-xs text-muted">{{ $item->project->name ?? 'No project chosen' }} · {{ $item->month_count }} this month</p></div>
                        @unless ($item->is_active)<x-ui.badge>Off</x-ui.badge>@endunless
                        @if ($item->is_active && ! $item->project)<x-ui.badge colour="warning">Choose project</x-ui.badge>@endif
                        <x-ui.button size="sm" variant="ghost" wire:click="sendTest({{ $item->id }})" :aria-label="'Send a test lead for '.$item->name">Send test</x-ui.button>
                        <x-ui.button size="sm" variant="secondary" wire:click="edit({{ $item->id }})" :aria-label="'Edit '.$item->name">Edit</x-ui.button>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>

    <x-ui.slide-over :title="$form->name ?? 'Lead form'" id="lead-form" wire:model="open">
        @if ($form)
            <x-crm.sheet-form :labels="['project_id' => 'Project'] + collect($form->questions)->mapWithKeys(fn ($question, $index) => ['fields.'.$index => $question['label']])->all()" :show="$showErrorSummary">
                <x-ui.toggle label="Bring in leads from this form" name="is_active" wire:model="is_active" />
                <x-ui.select label="Project" name="project_id" placeholder="No project yet" :options="$projects + ($form->project ? [$form->project_id => $form->project->name] : [])" wire:model="project_id" />
                <p class="border-t border-line pt-4 text-sm font-semibold">What each answer fills</p>
                @foreach ($form->questions ?? [] as $index => $question)
                    <x-ui.select wire:key="question-{{ $form->id }}-{{ $index }}" :label="$question['label']" name="fields.{{ $index }}" :options="$choices" wire:model="fields.{{ $index }}" />
                @endforeach
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>

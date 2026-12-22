<div class="flex flex-col gap-4">
    <x-layout.page-header title="Pipeline" description="Drag a card to move it, or use its Stage button">
        <div class="grid w-full grid-cols-2 gap-3 sm:w-auto sm:grid-flow-col sm:auto-cols-[12rem]">
            <x-ui.select label="Project" name="project" placeholder="All projects" :options="$projects" wire:model.live="project" />
            @if ($people)<x-ui.select label="Owner" name="owner" placeholder="Everyone" :options="$people" wire:model.live="owner" />@endif
        </div>
    </x-layout.page-header>

    <div class="-mx-4 flex snap-x snap-mandatory gap-3 overflow-x-auto px-4 pb-3 sm:mx-0 sm:snap-none sm:px-0" tabindex="0" role="region" aria-label="Pipeline board">
        @foreach ($columns as $column)
            <section wire:key="column-{{ $column['stage']->id }}-{{ $drawing }}" aria-labelledby="stage-{{ $column['stage']->id }}" class="flex w-[17rem] shrink-0 snap-center flex-col gap-2 rounded-card bg-sunken p-2.5">
                <h2 id="stage-{{ $column['stage']->id }}" class="flex items-center justify-between px-1 text-sm font-semibold">{{ $column['stage']->label }}<span class="num text-xs text-muted">{{ $column['total'] }}</span></h2>
                <ul wire:sort="drop" wire:sort:group="stages" wire:sort:group-id="{{ $column['stage']->id }}" class="flex min-h-24 flex-1 flex-col gap-2">
                    @foreach ($column['leads'] as $lead)
                        @php $due = $lead->nextFollowUp; @endphp
                        <li wire:key="lead-{{ $lead->id }}-{{ $drawing }}" wire:sort:item="{{ $lead->id }}" data-lead="{{ $lead->id }}" @class(['cursor-grab rounded-control border border-l-4 border-line bg-surface p-3 shadow-card', 'border-l-danger' => $due?->isOverdue(), 'border-l-warning' => $due && ! $due->isOverdue() && $due->due_at->isToday(), 'border-l-success' => $due && ! $due->isOverdue() && ! $due->due_at->isToday()])>
                            <a href="{{ route('leads.show', $lead) }}" draggable="false" class="block text-sm font-semibold hover:underline">{{ $lead->customer->name }}</a>
                            <p class="num text-xs text-muted">{{ $lead->projectName() }}@if ($lead->requirement?->budgetLabel()) · {{ $lead->requirement->budgetLabel() }}@endif</p>
                            @if ($lead->callStatus)<x-ui.badge :colour="$lead->callStatus->colour" class="mt-1.5">{{ $lead->callStatusLabel() }}</x-ui.badge>@endif
                            <div class="mt-1 flex items-center justify-between gap-2"><x-crm.due :follow-up="$due" />
                                <button type="button" wire:sort:ignore x-on:click="$dispatch('open-stage', { lead: {{ $lead->id }} })" aria-label="Change stage of {{ $lead->customer->name }}" class="-mb-1.5 -mr-1.5 min-h-9 rounded-lg px-2 text-xs font-semibold text-brand-ink hover:bg-brand-soft pointer-coarse:min-h-control">Stage</button></div>
                        </li>
                    @endforeach
                </ul>
                @if ($column['total'] > $column['leads']->count())<a href="{{ route('leads.index', array_filter(['stage' => $column['stage']->id, 'project' => $project, 'owner' => $owner])) }}" class="flex min-h-control items-center justify-center text-xs font-semibold text-brand-ink underline underline-offset-2">See all {{ $column['total'] }}</a>@endif
            </section>
        @endforeach
        @foreach ($endings as $stage)
            <section wire:key="ending-{{ $stage->id }}-{{ $drawing }}" aria-labelledby="stage-{{ $stage->id }}" class="flex w-36 shrink-0 flex-col gap-2 rounded-card border-2 border-dashed border-line p-2.5">
                <h2 id="stage-{{ $stage->id }}" class="px-1 text-sm font-semibold">{{ $stage->label }}</h2>
                <ul wire:sort="drop" wire:sort:group="stages" wire:sort:group-id="{{ $stage->id }}" class="min-h-24 flex-1"></ul>
                <p class="px-1 text-xs text-muted">Drop here to close</p>
            </section>
        @endforeach
    </div>

    <x-crm.sheets />
</div>

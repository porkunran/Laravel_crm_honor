{{-- The filter row of a page that uses WithReportFilters. --}}
@props(['options', 'period', 'compareWith' => null])
@use(App\Domain\Reports\Period)
<div {{ $attributes->class('flex flex-col gap-2') }}>
    <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
        <label class="sm:w-40"><span class="sr-only">Period</span><select wire:model.live="period" class="control">@foreach (Period::PRESETS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
        @if ($compareWith)<label class="sm:w-48"><span class="sr-only">Compare with</span><select wire:model.live="compare" class="control"><option value="previous">vs period before</option><option value="last_year">vs last year</option></select></label>@endif
        <label class="sm:w-40"><span class="sr-only">Project</span><select wire:model.live="project" class="control"><option value="">All projects</option>@foreach ($options['projects'] as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
        <label class="sm:w-40"><span class="sr-only">Source</span><select wire:model.live="source" class="control"><option value="">All sources</option>@foreach ($options['sources'] as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
        @if ($options['people'])<label class="sm:w-44"><span class="sr-only">Executive</span><select wire:model.live="person" class="control"><option value="">Everyone</option>@foreach ($options['people'] as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>@endif
    </div>
    @if ($this->period === 'custom')
        <div class="grid grid-cols-2 gap-2 sm:max-w-sm">
            <x-ui.date-picker label="From" name="from" :value="$this->from" :max="today()->toDateString()" wire:model.live="from" />
            <x-ui.date-picker label="To" name="to" :value="$this->to" :max="today()->toDateString()" wire:model.live="to" />
        </div>
    @endif
    <p class="num text-xs text-muted" aria-live="polite">{{ $period->label() }}@if ($compareWith) compared with {{ $compareWith->label() }}@endif</p>
</div>

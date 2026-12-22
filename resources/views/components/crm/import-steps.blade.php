{{-- Where an import stands. $step is 1 to 4, or 'names'. Leads of an old CRM have that one step more. --}}
@props(['step', 'history' => false])
@php
    $steps = $history ? ['Upload', 'Match columns', 'Match old names', 'Check and preview', 'Import'] : ['Upload', 'Match columns', 'Check and preview', 'Import'];
    $step = $step === 'names' ? 3 : ($history && $step > 2 ? $step + 1 : $step);
@endphp
<ol class="flex flex-wrap items-center gap-x-4 gap-y-2 text-[13px]" aria-label="Steps">
    @foreach ($steps as $index => $label)
        <li @if ($step === $index + 1) aria-current="step" @endif @class(['flex items-center gap-2', 'font-semibold text-ink' => $step === $index + 1, 'text-muted' => $step !== $index + 1])>
            <span @class(['num flex size-6 items-center justify-center rounded-full text-xs font-semibold', 'bg-success-soft text-success-ink' => $step > $index + 1, 'bg-brand text-on-brand' => $step === $index + 1, 'bg-sunken' => $step < $index + 1])>@if ($step > $index + 1)<x-ui.icon name="check" class="size-3.5" /><span class="sr-only">Done:</span>@else{{ $index + 1 }}@endif</span>{{ $label }}
        </li>
    @endforeach
</ol>

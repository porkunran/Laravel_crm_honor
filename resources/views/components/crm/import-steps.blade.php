{{-- Where an import stands. $step is 1 to 4. --}}
@props(['step'])
<ol class="flex flex-wrap items-center gap-x-4 gap-y-2 text-[13px]" aria-label="Steps">
    @foreach (['Upload', 'Match columns', 'Check and preview', 'Import'] as $index => $label)
        <li @if ($step === $index + 1) aria-current="step" @endif @class(['flex items-center gap-2', 'font-semibold text-ink' => $step === $index + 1, 'text-muted' => $step !== $index + 1])>
            <span @class(['num flex size-6 items-center justify-center rounded-full text-xs font-semibold', 'bg-success-soft text-success-ink' => $step > $index + 1, 'bg-brand text-on-brand' => $step === $index + 1, 'bg-sunken' => $step < $index + 1])>@if ($step > $index + 1)<x-ui.icon name="check" class="size-3.5" /><span class="sr-only">Done:</span>@else{{ $index + 1 }}@endif</span>{{ $label }}
        </li>
    @endforeach
</ol>

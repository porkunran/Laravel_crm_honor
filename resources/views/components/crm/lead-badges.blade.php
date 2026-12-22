@props(['lead', 'stale' => false])
<x-ui.badge :colour="$lead->stage->colour">{{ $lead->stage->label }}</x-ui.badge>
@if ($lead->isOpen() && $lead->callStatus)<x-ui.badge :colour="$lead->callStatus->colour">{{ $lead->callStatusLabel() }}</x-ui.badge>@endif
@if ($lead->is_high_priority)<x-ui.badge colour="warning"><x-ui.icon name="star" class="size-3" />High priority</x-ui.badge>@endif
@if ($missing = $lead->missingDetails())<x-ui.badge colour="warning">Incomplete: {{ implode(', ', $missing) }}</x-ui.badge>@endif
@if ($stale)<x-ui.badge colour="danger">Stale</x-ui.badge>@endif

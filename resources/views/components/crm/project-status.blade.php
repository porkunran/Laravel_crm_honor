@props(['project'])
@if ($project->is_draft)<x-ui.badge colour="warning">Draft</x-ui.badge>
@else<x-ui.badge :colour="$project->status->takesEnquiries() ? 'success' : 'neutral'">{{ $project->status->label() }}</x-ui.badge>@endif

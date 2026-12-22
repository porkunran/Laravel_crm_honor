{{-- The first photo of a project; its media relation must be loaded. --}}
@props(['project'])
@php $photo = $project->media->first(fn ($media) => $media->kind === \App\Enums\MediaKind::Photo); @endphp
@if ($photo)
    <img src="{{ route('projects.media', [$project, $photo]) }}" alt="Photo of {{ $project->name }}" loading="lazy" {{ $attributes->class('object-cover') }}>
@else
    <span aria-hidden="true" {{ $attributes->class('flex items-center justify-center bg-brand-soft text-brand-ink') }}><x-ui.icon name="building" class="size-8" /></span>
@endif

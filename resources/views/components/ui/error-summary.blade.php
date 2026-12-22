{{-- Shown at the top of a form after a failed save. $labels maps field name => label. --}}
@props(['labels' => [], 'show' => true])
@if ($show && $errors->any())
    <div role="alert" {{ $attributes->class('flex flex-col gap-1.5 rounded-control border-[1.5px] border-danger bg-danger-soft px-3.5 py-3 text-danger-ink') }}>
        <p class="text-sm font-bold">{{ trans_choice('{1} 1 thing to fix before saving|[2,*] :count things to fix before saving', count($errors->keys())) }}</p>
        @foreach ($errors->messages() as $field => $messages)
            @if (isset($labels[$field]))
                <a href="#f-{{ str_replace(['.', '_'], '-', $field) }}" x-data x-on:click.prevent="document.getElementById($el.hash.slice(1))?.focus()" class="text-[13px] underline underline-offset-2">{{ $labels[$field] }}: {{ $messages[0] }}</a>
            @else
                <p class="text-[13px]">{{ $messages[0] }}</p>
            @endif
        @endforeach
    </div>
@endif

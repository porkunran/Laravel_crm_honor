@props(['cards'])
<div {{ $attributes->class('grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6') }}>
    @foreach ($cards as $card)
        <x-ui.kpi-card :label="$card['label']" :value="$card['value']" :href="$card['url']" :delta="$card['change']->text" :direction="$card['change']->direction" :good="$card['change']->isGood" />
    @endforeach
</div>

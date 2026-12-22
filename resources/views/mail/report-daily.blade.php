@use(App\Domain\Reports\RecordLink)
@use(App\Enums\Measure)
@php $leads = $total->get(Measure::Leads); @endphp
<x-mail.report :title="'Good morning, '.$name" :subtitle="$isManager ? 'What came in, and what your team has to do today' : 'What came in, and what to do today'" :$link>
    <x-mail.section :title="'New leads '.($period->days() > 1 ? 'this weekend' : 'yesterday').': '.$leads">
        @forelse ($sources as $row)<x-mail.row :cells="[$row['name'], $row['numbers']->get(Measure::Leads)]" :url="RecordLink::to(Measure::Leads, $scope, $period, source: $row['id'])" />@empty<tr><td style="color:#4b5563">None ({{ $period->label() }})</td></tr>@endforelse
    </x-mail.section>
    @if ($overdueTotal)
        <x-mail.section :title="'Overdue follow-ups: '.$overdueTotal" :more="$overdueTotal - $overdue->count()" :url="route('follow-ups')">
            @foreach ($overdue as $item)<x-mail.row :cells="[$item->customer->name, $item->due_at->format('d/m/Y g:i a')]" :url="route('leads.show', $item->lead_id)" :note="$item->title.($isManager ? ' · '.($item->assignee->name ?? 'No owner') : '')" />@endforeach
        </x-mail.section>
    @endif
    <x-mail.section :title="'Follow-ups due today: '.$todayTotal" :more="$todayTotal - $today->count()" :url="route('follow-ups')">
        @forelse ($today as $item)<x-mail.row :cells="[$item->customer->name, $item->due_at->format('g:i a')]" :url="route('leads.show', $item->lead_id)" :note="$item->title.($isManager ? ' · '.($item->assignee->name ?? 'No owner') : '')" />@empty<tr><td style="color:#4b5563">None</td></tr>@endforelse
    </x-mail.section>
    <x-mail.section :title="'Site visits today: '.$visitsTotal" :more="$visitsTotal - $visits->count()" :url="route('visits')">
        @forelse ($visits as $visit)<x-mail.row :cells="[$visit->customer->name, $visit->scheduled_at->format('g:i a')]" :url="route('leads.show', $visit->lead_id)" :note="$visit->projectName().($isManager ? ' · '.($visit->assignee->name ?? 'No owner') : '')" />@empty<tr><td style="color:#4b5563">None</td></tr>@endforelse
    </x-mail.section>
    @if ($matchesTotal)
        <x-mail.section :title="'Past customers who fit a project: '.$matchesTotal" :more="$matchesTotal - $matches->count()" :url="route('matches')">
            @foreach ($matches as $match)<x-mail.row :cells="[$match->customer->name, $match->score.' / 100']" :url="route('matches', ['project' => $match->project_id])" :note="$match->project->name.($isManager ? ' · '.($match->customer->owner->name ?? 'No owner') : '')" />@endforeach
        </x-mail.section>
    @endif
</x-mail.report>

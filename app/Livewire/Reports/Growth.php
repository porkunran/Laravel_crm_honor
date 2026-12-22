<?php

namespace App\Livewire\Reports;

use App\Domain\Reports\Numbers;
use App\Domain\Reports\Period;
use App\Domain\Reports\ReportScope;
use App\Enums\LeadFact;
use App\Enums\Measure;
use App\Enums\PermissionName;
use App\Livewire\Concerns\WithActor;
use App\Models\Lead;
use App\Models\Project;
use App\Queries\GrowthReport;
use App\Queries\KpiCards;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** One day, week or month against the one before: the page each report email opens. */
#[Title('Reports')]
class Growth extends Component
{
    use WithActor;

    public const TABS = ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly'];

    #[Url(except: 'month')]
    public string $tab = 'month';

    /** Any day inside the period on show; empty for the latest. */
    #[Url(except: '')]
    public string $date = '';

    #[Url(except: 'previous')]
    public string $compare = 'previous';

    #[Url(except: '')]
    public string $project = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Lead::class);
    }

    public function updatedTab(): void
    {
        $this->date = '';
    }

    public function shift(int $steps): void
    {
        $day = $this->day();
        $moved = match ($this->unit()) {
            'day' => $day->addDays($steps),
            'week' => $day->addWeeks($steps),
            default => $day->startOfMonth()->addMonths($steps),
        };
        $this->date = $moved->min(CarbonImmutable::today())->toDateString();
    }

    public function render(GrowthReport $growth, KpiCards $cards): View
    {
        $viewer = $this->actor();
        $unit = $this->unit();
        $day = $this->day();
        $period = match ($unit) {
            'day' => Period::day($day),
            'week' => Period::week($day),
            default => Period::month($day),
        };
        $before = $this->compare === 'last_year' ? $period->lastYear() : $period->previous();
        $scope = ReportScope::for($viewer, (int) $this->project ?: null);
        $isManager = $viewer->can(PermissionName::ViewTeam->value);

        return view('livewire.reports.growth', [
            'unit' => $unit,
            'period' => $period,
            'before' => $before,
            'scope' => $scope,
            'isManager' => $isManager,
            'isLatest' => $period->to->isToday(),
            'cards' => $cards->get($scope, $period, $before, inTime: ! $isManager),
            'changes' => $growth->changes($scope, $period, $before),
            'trend' => $this->trend($growth, $scope, $period, $unit),
            'people' => $isManager ? $growth->split('user_id', $scope, $period) : [],
            'sources' => $growth->split('source_id', $scope, $period, $before),
            'byProject' => $growth->split('project_id', $scope, $period),
            'reasons' => $growth->leadsBy(LeadFact::Reason, Measure::Lost, $scope, $period, $before),
            'funnel' => $growth->funnel($scope, $period),
            'projects' => Project::query()->where('is_draft', false)->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    /** @return list<array{name: string, period: Period, numbers: Numbers}> 14 days, 12 weeks or 12 months up to the period on show, newest last */
    private function trend(GrowthReport $growth, ReportScope $scope, Period $period, string $unit): array
    {
        $rows = match ($unit) {
            'day' => $growth->days($scope, new Period($period->to->subDays(13), $period->to)),
            'week' => $growth->days($scope, new Period($period->from->subWeeks(11), $period->to), byWeek: true),
            default => $growth->months($scope, $period),
        };
        $trend = [];

        foreach ($rows as $first => $numbers) {
            $start = CarbonImmutable::parse($first);
            $of = match ($unit) {
                'day' => Period::day($start),
                'week' => Period::week($start),
                default => Period::month($start),
            };
            $trend[] = ['name' => $start->format($unit === 'month' ? 'M y' : 'd M'), 'period' => new Period($of->from, $of->to->min($period->to), $of->unit), 'numbers' => $numbers];
        }

        return $trend;
    }

    /** @return 'day'|'week'|'month' */
    private function unit(): string
    {
        return match ($this->tab) {
            'day' => 'day',
            'week' => 'week',
            default => 'month',
        };
    }

    /** The daily report opens on yesterday, the last full day. */
    private function day(): CarbonImmutable
    {
        return (Period::date($this->date) ?? ($this->tab === 'day' ? CarbonImmutable::yesterday() : CarbonImmutable::today()))->min(CarbonImmutable::today());
    }
}

<?php

namespace App\Livewire\Reports;

use App\Enums\LeadFact;
use App\Enums\PermissionName;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithReportFilters;
use App\Queries\GrowthReport;
use App\Queries\WinLossReport;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Why projects and leads succeed or fail. */
#[Title('Win / loss')]
class WinLoss extends Component
{
    use WithActor, WithReportFilters;

    /** What the lost reasons are split by. */
    #[Url(except: 'by_project')]
    public string $split = 'by_project';

    public function mount(): void
    {
        $this->authorize(PermissionName::ViewTeam->value);
    }

    public function render(WinLossReport $report, GrowthReport $growth): View
    {
        $viewer = $this->actor();
        $period = $this->chosenPeriod();
        $before = $this->comparedPeriod($period);
        $scope = $this->reportScope($viewer);
        $split = isset(WinLossReport::SPLITS[$this->split]) ? $this->split : 'by_project';
        $funnel = $growth->funnel($scope, $period);

        return view('livewire.reports.win-loss', [
            'shown' => $period,
            'before' => $before,
            'scope' => $scope,
            'options' => $this->reportOptions($viewer),
            'total' => $growth->total($scope, $period),
            'reasons' => $report->reasons($scope, $period, $before),
            'splitBy' => $split,
            'splits' => $report->reasonsBy(LeadFact::from($split), $scope, $period),
            'projects' => $growth->split('project_id', $scope, $period, $before),
            'funnel' => $funnel,
            'weakest' => WinLossReport::weakestStep($funnel),
            'objections' => $report->objections($scope, $period),
            'gaps' => $report->demandGap($scope, $period),
            'noProject' => $report->noProjectReason(),
            'patterns' => ['How soon we called' => [LeadFact::Response, $report->patterns(LeadFact::Response, $scope, $period)], 'Follow-ups done' => [LeadFact::FollowUps, $report->patterns(LeadFact::FollowUps, $scope, $period)],
                'Source' => [LeadFact::Source, $report->patterns(LeadFact::Source, $scope, $period)], 'Executive' => [LeadFact::Person, $report->patterns(LeadFact::Person, $scope, $period)]],
            'daysToBook' => $report->daysToBook($scope, $period),
            'months' => $growth->months($scope, $period, 6),
            'reasonTrend' => $report->reasonTrend($scope, $period),
        ]);
    }
}

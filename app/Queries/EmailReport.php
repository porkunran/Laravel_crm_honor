<?php

namespace App\Queries;

use App\Domain\Reports\Period;
use App\Domain\Reports\ReportScope;
use App\Enums\LeadFact;
use App\Enums\Measure;
use App\Enums\PermissionName;
use App\Enums\ReportKind;
use App\Enums\VisitStatus;
use App\Models\User;
use Carbon\CarbonImmutable;

/** What goes into the report emails. The numbers are the same as on the report pages. */
final class EmailReport
{
    /** Longer lists end in "and 12 more", with a link. */
    private const ROWS = 10;

    public function __construct(private readonly GrowthReport $growth, private readonly KpiCards $cards, private readonly FollowUpAgenda $agenda, private readonly VisitListQuery $visits, private readonly MatchInbox $matches) {}

    /** @return array<string, mixed> what came in, and what to do today */
    public function daily(User $user, CarbonImmutable $day): array
    {
        $period = ReportKind::Daily->period($day);
        $scope = ReportScope::for($user);
        $overdue = $this->agenda->overdue($user);
        $today = $this->agenda->due($user, $day->startOfDay(), $day->endOfDay());
        $visits = $this->visits->between($user, $day, $day)->where('status', VisitStatus::Scheduled)->get();
        $matches = $this->matches->get($user);

        return [
            'period' => $period, 'scope' => $scope, 'isManager' => $user->can(PermissionName::ViewTeam->value),
            'total' => $this->growth->total($scope, $period),
            'sources' => array_values(array_filter($this->growth->split('source_id', $scope, $period), fn (array $row) => $row['numbers']->get(Measure::Leads) > 0)),
            'today' => $today->take(self::ROWS), 'todayTotal' => $today->count(),
            'overdue' => $overdue->take(self::ROWS), 'overdueTotal' => $overdue->count(),
            'visits' => $visits->take(self::ROWS), 'visitsTotal' => $visits->count(),
            'matchesTotal' => $this->matches->counts($user)['new'], 'matches' => $matches->limit(self::ROWS)->get(),
        ];
    }

    /** @return array<string, mixed> a week or month against the one before; the month also against last year */
    public function summary(ReportKind $kind, ReportScope $scope, CarbonImmutable $day): array
    {
        $period = $kind->period($day);
        $before = $period->previous();
        $isMonth = $kind === ReportKind::Monthly;
        $lastYear = $period->lastYear();

        return [
            'period' => $period, 'before' => $before, 'scope' => $scope,
            'cards' => $this->cards->get($scope, $period, $before),
            'yearCards' => $isMonth ? $this->cards->get($scope, $period, $lastYear) : null,
            'changes' => $this->growth->changes($scope, $period, $before),
            'people' => $this->growth->split('user_id', $scope, $period),
            'funnel' => $isMonth ? $this->growth->funnel($scope, $period) : [],
            'projects' => $isMonth ? $this->growth->split('project_id', $scope, $period) : [],
            'reasons' => $isMonth ? array_slice($this->growth->leadsBy(LeadFact::Reason, Measure::Lost, $scope, $period, $before), 0, 3) : [],
            ...$this->bestAndWeakest($scope, $period, $before),
        ];
    }

    /** @return array{best: list<array<string, mixed>>, weakest: list<array<string, mixed>>} up to three sources each: bookings count first, then visits, then leads */
    private function bestAndWeakest(ReportScope $scope, Period $period, Period $before): array
    {
        $rows = array_values(array_filter($this->growth->split('source_id', $scope, $period, $before), fn (array $row) => $row['numbers']->get(Measure::Leads) + $row['before']?->get(Measure::Leads) > 0));
        $worth = fn (array $row) => [$row['numbers']->get(Measure::Bookings), $row['numbers']->get(Measure::VisitsDone), $row['numbers']->get(Measure::Leads)];
        usort($rows, fn (array $a, array $b) => $worth($b) <=> $worth($a));

        return ['best' => array_slice($rows, 0, 3), 'weakest' => array_reverse(array_slice($rows, max(3, count($rows) - 3)))];
    }
}

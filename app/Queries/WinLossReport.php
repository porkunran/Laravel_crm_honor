<?php

namespace App\Queries;

use App\Domain\Reports\Numbers;
use App\Domain\Reports\Period;
use App\Domain\Reports\ReportScope;
use App\Domain\Support\MasterData;
use App\Enums\LeadFact;
use App\Enums\Measure;

/** Why leads and projects succeed or fail. */
final class WinLossReport
{
    /** A step from fewer leads than this says too little to be called the weakest. */
    private const ENOUGH_LEADS = 5;

    /** @var array<string, string> what lost reasons are split by */
    public const SPLITS = ['by_project' => 'Project', 'by_source' => 'Source', 'by_person' => 'Executive', 'stage' => 'Stage lost at', 'band' => 'Budget'];

    public function __construct(private readonly GrowthReport $growth, private readonly LeadFacts $facts, private readonly MasterData $masterData) {}

    /** @return list<array{id: int, name: string, count: int, percent: float|null, before: int|null}> */
    public function reasons(ReportScope $scope, Period $period, ?Period $compare = null): array
    {
        return $this->growth->leadsBy(LeadFact::Reason, Measure::Lost, $scope, $period, $compare);
    }

    /**
     * For each project, source, person, stage or budget: how many leads were lost and the main reasons.
     *
     * @return list<array{id: int, name: string, count: int, reasons: list<array{id: int, name: string, count: int, percent: float|null}>}>
     */
    public function reasonsBy(LeadFact $split, ReportScope $scope, Period $period): array
    {
        $rows = MeasuredRecords::of(Measure::Lost)->within($scope, $period)->toBase()
            ->selectRaw("{$this->facts->sql($split)} as fact, {$this->facts->sql(LeadFact::Reason)} as reason, count(*) as total")->groupBy('fact', 'reason')->orderByDesc('total')->orderBy('reason')->get();
        [$names, $reasons] = [$this->facts->labels($split), $this->facts->labels(LeadFact::Reason)];

        return array_values($rows->groupBy('fact')->map(function ($rows, int|string $fact) use ($names, $reasons) {
            $all = (int) $rows->sum('total');

            return ['id' => (int) $fact, 'name' => $names[(int) $fact] ?? 'Unknown', 'count' => $all,
                'reasons' => array_values($rows->take(3)->map(fn ($row) => ['id' => (int) $row->reason, 'name' => $reasons[(int) $row->reason] ?? 'Unknown', 'count' => (int) $row->total, 'percent' => Numbers::percent((int) $row->total, $all)])->all())];
        })->sortByDesc('count')->all());
    }

    /**
     * The step that loses the largest share of the leads that got to it.
     *
     * @param  list<array{step: int, label: string, count: int, percent: float|null, kept: float|null}>  $funnel
     */
    public static function weakestStep(array $funnel): ?int
    {
        $weakest = null;

        foreach ($funnel as $index => $step) {
            if ($step['kept'] !== null && $funnel[$index - 1]['count'] >= self::ENOUGH_LEADS && $step['kept'] < 100 && ($weakest === null || $step['kept'] < $funnel[$weakest]['kept'])) {
                $weakest = $index;
            }
        }

        return $weakest;
    }

    /** @return list<array{id: int, name: string, count: int, visits: int}> out of the visits done with feedback */
    public function objections(ReportScope $scope, Period $period): array
    {
        $visits = fn () => MeasuredRecords::of(Measure::VisitsDone)->within($scope, $period)->join('visit_feedback', fn ($join) => $join->on('visit_feedback.site_visit_id', '=', 'site_visits.id')->whereNull('visit_feedback.deleted_at'))->toBase();
        $total = $visits()->count();
        $names = $this->facts->labels(LeadFact::Objection);

        return array_values($visits()->join('objection_visit_feedback as raised', 'raised.visit_feedback_id', '=', 'visit_feedback.id')->select([])->selectRaw('raised.objection_id as objection, count(distinct site_visits.id) as total')->groupBy('objection')->orderByDesc('total')->orderBy('objection')->get()
            ->map(fn ($row) => ['id' => (int) $row->objection, 'name' => $names[(int) $row->objection] ?? 'Unknown', 'count' => (int) $row->total, 'visits' => $total])->all());
    }

    /**
     * What customers wanted when we had no project for them.
     *
     * @return list<array{place: int, bhk: int, band: int, name: string, count: int}>
     */
    public function demandGap(ReportScope $scope, Period $period, int $limit = 8): array
    {
        [$places, $bhk, $bands] = [$this->facts->labels(LeadFact::Place), $this->facts->labels(LeadFact::Bhk), $this->facts->labels(LeadFact::Band)];

        return array_values(MeasuredRecords::of(Measure::Lost)->within($scope, $period)->toBase()->where('leads.lost_reason_id', $this->noProjectReason())
            ->leftJoin('requirement_localities as wanted', 'wanted.requirement_id', '=', 'leads.requirement_id')->leftJoin('localities', 'localities.id', '=', 'wanted.locality_id')
            ->selectRaw("coalesce(localities.parent_id, localities.id, 0) as place, {$this->facts->sql(LeadFact::Bhk)} as bhk, {$this->facts->sql(LeadFact::Band)} as band, count(distinct leads.id) as total")
            ->groupBy('place', 'bhk', 'band')->orderByDesc('total')->orderBy('place')->orderBy('bhk')->limit($limit)->get()
            ->map(fn ($row) => ['place' => (int) $row->place, 'bhk' => (int) $row->bhk, 'band' => (int) $row->band, 'count' => (int) $row->total,
                'name' => implode(', ', [$bhk[(int) $row->bhk], $bands[(int) $row->band], $places[(int) $row->place] ?? 'Unknown'])])->all());
    }

    public function noProjectReason(): int
    {
        return $this->masterData->option('lost_reason.no_matching_project')->id;
    }

    /**
     * The win rate of closed leads by one fact.
     *
     * @return list<array{id: int, name: string, won: int, closed: int, rate: float|null}>
     */
    public function patterns(LeadFact $fact, ReportScope $scope, Period $period): array
    {
        $won = $this->totals($fact, Measure::Won, $scope, $period);
        $lost = $this->totals($fact, Measure::Lost, $scope, $period);
        $rows = [];

        foreach ($this->facts->labels($fact) as $id => $name) {
            $closed = ($won[$id] ?? 0) + ($lost[$id] ?? 0);

            if ($closed > 0) {
                $rows[] = ['id' => $id, 'name' => $name, 'won' => $won[$id] ?? 0, 'closed' => $closed, 'rate' => Numbers::percent($won[$id] ?? 0, $closed)];
            }
        }

        return $rows;
    }

    /** Days between the enquiry and the booking, for half of the bookings. */
    public function daysToBook(ReportScope $scope, Period $period): ?int
    {
        $days = MeasuredRecords::of(Measure::Bookings)->within($scope, $period)->toBase()->select([])->selectRaw('greatest(datediff(bookings.booked_on, leads.created_at), 0) as days')->pluck('days')->median();

        return $days === null ? null : (int) round($days);
    }

    /**
     * Leads lost per month for the reasons that count most.
     *
     * @return array{months: list<string>, reasons: list<array{id: int, name: string, counts: list<int>}>}
     */
    public function reasonTrend(ReportScope $scope, Period $last, int $count = 6, int $top = 5): array
    {
        $first = $last->to->startOfMonth()->subMonthsNoOverflow($count - 1);
        $rows = MeasuredRecords::of(Measure::Lost)->within($scope, new Period($first, $last->to))->toBase()
            ->selectRaw("{$this->facts->sql(LeadFact::Reason)} as reason, date_format(leads.closed_at, '%Y-%m-01') as month, count(*) as total")->groupBy('reason', 'month')->get();
        $months = array_map(fn (int $offset) => $first->addMonthsNoOverflow($offset)->toDateString(), range(0, $count - 1));
        $names = $this->facts->labels(LeadFact::Reason);

        return ['months' => $months, 'reasons' => array_values($rows->groupBy('reason')->sortByDesc(fn ($rows) => (int) $rows->sum('total'))->take($top)->map(fn ($rows, int|string $reason) => [
            'id' => (int) $reason, 'name' => $names[(int) $reason] ?? 'Unknown', 'counts' => array_map(fn (string $month) => (int) ($rows->firstWhere('month', $month)->total ?? 0), $months),
        ])->all())];
    }

    /** @return array<int, int> */
    private function totals(LeadFact $fact, Measure $measure, ReportScope $scope, Period $period): array
    {
        return array_column($this->growth->leadsBy($fact, $measure, $scope, $period), 'count', 'id');
    }
}

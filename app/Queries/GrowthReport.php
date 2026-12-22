<?php

namespace App\Queries;

use App\Domain\Reports\Numbers;
use App\Domain\Reports\Period;
use App\Domain\Reports\ReportScope;
use App\Enums\LeadFact;
use App\Enums\Measure;

/** The numbers, funnel and splits that the dashboard, the report pages and the emails share. */
final class GrowthReport
{
    public function __construct(private readonly Metrics $metrics, private readonly LeadFacts $facts) {}

    public function total(ReportScope $scope, Period $period): Numbers
    {
        return $this->metrics->total($scope, $period);
    }

    /** Half of the enquiries that were contacted had their first call or message within this many working minutes. */
    public function medianResponse(ReportScope $scope, Period $period): ?int
    {
        $query = fn () => MeasuredRecords::of(Measure::Leads)->within($scope, $period)->toBase()->whereNotNull('leads.first_contacted_at')->whereNotNull('leads.first_response_due_at');
        $count = $query()->count();

        if ($count === 0) {
            return null;
        }

        $middle = $query()->selectRaw("{$this->facts->responseMinutes()} as minutes")->orderBy('minutes')->offset(intdiv($count - 1, 2))->limit($count % 2 ? 1 : 2)->pluck('minutes');

        return (int) round(max(0, (float) $middle->avg()));
    }

    /**
     * How far the leads of this period got.
     *
     * @return list<array{step: int, label: string, count: int, percent: float|null, kept: float|null}> percent of all, and of the step before
     */
    public function funnel(ReportScope $scope, Period $period): array
    {
        $reached = MeasuredRecords::of(Measure::ValidLeads)->within($scope, $period)->toBase()->selectRaw("{$this->facts->sql(LeadFact::Reached)} as step, count(*) as total")->groupBy('step')->pluck('total', 'step');
        $all = (int) $reached->sum();
        $before = null;
        $steps = [];

        foreach (LeadFacts::STEPS as $step => $label) {
            $count = (int) $reached->filter(fn (mixed $total, int|string $at) => (int) $at >= $step)->sum();
            $steps[] = ['step' => $step, 'label' => $label, 'count' => $count, 'percent' => Numbers::percent($count, $all), 'kept' => $before === null ? null : Numbers::percent($count, $before)];
            $before = $count;
        }

        return $steps;
    }

    /**
     * @param  'user_id'|'source_id'|'project_id'  $dimension
     * @return list<array{id: int, name: string, numbers: Numbers, before: Numbers|null}> most leads first
     */
    public function split(string $dimension, ReportScope $scope, Period $period, ?Period $compare = null): array
    {
        $names = $this->facts->labels(['user_id' => LeadFact::Person, 'source_id' => LeadFact::Source, 'project_id' => LeadFact::Project][$dimension]);
        $before = $compare ? $this->metrics->by($dimension, $scope, $compare) : [];
        $rows = [];

        foreach ($this->metrics->by($dimension, $scope, $period) as $id => $numbers) {
            $rows[] = ['id' => (int) $id, 'name' => $names[(int) $id] ?? 'Unknown', 'numbers' => $numbers, 'before' => $compare ? ($before[$id] ?? new Numbers) : null];
        }

        usort($rows, fn (array $a, array $b) => [$b['numbers']->get(Measure::Leads), $b['numbers']->get(Measure::Bookings), $a['name']] <=> [$a['numbers']->get(Measure::Leads), $a['numbers']->get(Measure::Bookings), $b['name']]);

        return $rows;
    }

    /**
     * Lead counts by one fact, largest first.
     *
     * @param  array<value-of<LeadFact>, string>  $where
     * @return list<array{id: int, name: string, count: int, percent: float|null, before: int|null}>
     */
    public function leadsBy(LeadFact $fact, Measure $measure, ReportScope $scope, Period $period, ?Period $compare = null, array $where = []): array
    {
        $count = function (Period $period) use ($fact, $measure, $scope, $where): array {
            $query = MeasuredRecords::of($measure)->within($scope, $period);

            foreach ($where as $key => $value) {
                $this->facts->filter($query, LeadFact::from($key), $value);
            }

            return $query->toBase()->selectRaw("{$this->facts->sql($fact)} as fact, count(*) as total")->groupBy('fact')->orderByDesc('total')->orderBy('fact')->pluck('total', 'fact')->map(fn (mixed $total) => (int) $total)->all();
        };

        $now = $count($period);
        $before = $compare ? $count($compare) : null;
        $labels = $this->facts->labels($fact);

        return array_map(fn (int $id, int $total) => ['id' => $id, 'name' => $labels[$id] ?? 'Unknown', 'count' => $total, 'percent' => Numbers::percent($total, array_sum($now)), 'before' => $before === null ? null : ($before[$id] ?? 0)], array_keys($now), $now);
    }

    /**
     * One entry per month, also for months without anything.
     *
     * @return array<string, Numbers> by first day of the month
     */
    public function months(ReportScope $scope, Period $last, int $count = 12): array
    {
        $first = $last->to->startOfMonth()->subMonthsNoOverflow($count - 1);
        $found = $this->metrics->by('month', $scope, new Period($first, $last->to));
        $months = [];

        for ($month = $first; $month->lte($last->to); $month = $month->addMonthNoOverflow()) {
            $months[$month->toDateString()] = $found[$month->format('Y-m')] ?? new Numbers;
        }

        return $months;
    }

    /** @return array<string, Numbers> by day, or by the Monday of each week */
    public function days(ReportScope $scope, Period $period, bool $byWeek = false): array
    {
        $found = $this->metrics->by('date', $scope, $period);
        $days = [];

        for ($day = $period->from; $day->lte($period->to); $day = $day->addDay()) {
            $key = ($byWeek ? $day->startOfWeek() : $day)->toDateString();
            $days[$key] = ($days[$key] ?? new Numbers)->plus($found[$day->toDateString()] ?? new Numbers);
        }

        return $days;
    }

    /**
     * What moved most, for the top of a report.
     *
     * @return array{improved: list<string>, declined: list<string>, watch: list<string>}
     */
    public function changes(ReportScope $scope, Period $period, Period $compare): array
    {
        [$now, $before] = [$this->total($scope, $period), $this->total($scope, $compare)];
        $changes = ['improved' => [], 'declined' => [], 'watch' => []];

        foreach ([Measure::Leads, Measure::VisitsDone, Measure::Bookings] as $measure) {
            [$a, $b] = [$now->get($measure), $before->get($measure)];

            // One or two more on a small number is chance, not a change.
            if (abs($a - $b) >= max(2, $b * 0.05)) {
                $changes[$a > $b ? 'improved' : 'declined'][] = "{$measure->label()}: {$a}, was {$b}";
            }
        }

        foreach (['Conversion' => [$now->conversion(), $before->conversion()], 'Contacted in time' => [$now->inTime(), $before->inTime()]] as $label => [$a, $b]) {
            if ($a !== null && $b !== null && abs($a - $b) >= 1) {
                $changes[$a > $b ? 'improved' : 'declined'][] = "{$label}: ".Numbers::percentText($a).', was '.Numbers::percentText($b);
            }
        }

        foreach ($this->split('source_id', $scope, $period, $compare) as $row) {
            [$a, $b] = [$row['numbers']->get(Measure::Leads), $row['before']?->get(Measure::Leads) ?? 0];

            if ($b >= 5 && $a <= $b * 0.6) {
                $changes['watch'][] = "{$row['name']} brought {$a} leads, was {$b}";
            } elseif ($a >= 10 && $row['numbers']->get(Measure::Bookings) === 0 && $row['numbers']->get(Measure::VisitsDone) === 0) {
                $changes['watch'][] = "{$row['name']}: {$a} leads and no visit yet";
            }
        }

        if ($now->get(Measure::VisitsMissed) > $before->get(Measure::VisitsMissed) && $now->get(Measure::VisitsMissed) >= 3) {
            $changes['watch'][] = "Customers who did not come: {$now->get(Measure::VisitsMissed)}, was {$before->get(Measure::VisitsMissed)}";
        }

        return $changes;
    }
}

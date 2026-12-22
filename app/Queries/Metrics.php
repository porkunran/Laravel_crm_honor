<?php

namespace App\Queries;

use App\Domain\Reports\Numbers;
use App\Domain\Reports\Period;
use App\Domain\Reports\ReportScope;
use App\Enums\Measure;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Reads the numbers: past days from daily_metrics, today (and any day not counted yet) live, kept for 5 minutes. */
final class Metrics
{
    private const LIVE_SECONDS = 300;

    public function total(ReportScope $scope, Period $period): Numbers
    {
        return $this->by('all', $scope, $period)['all'] ?? new Numbers;
    }

    /**
     * @param  'all'|'date'|'month'|'user_id'|'source_id'|'project_id'  $dimension
     * @return array<int|string, Numbers> by day (2027-01-31), month (2027-01) or id; what has none is under 0
     */
    public function by(string $dimension, ReportScope $scope, Period $period): array
    {
        $key = ['all' => "'all'", 'date' => 'date', 'month' => "date_format(date, '%Y-%m')"][$dimension] ?? "ifnull({$dimension}, 0)";
        $sums = implode(', ', array_map(fn (Measure $measure) => "sum({$measure->value}) as {$measure->value}", Measure::cases()));

        $query = DB::table('daily_metrics')->whereBetween('date', [$period->from->toDateString(), $period->to->toDateString()])->where('date', '<', today()->toDateString())->selectRaw("{$key} as dimension, {$sums}")->groupBy('dimension');
        $scope->apply($query, 'user_id', 'source_id', 'project_id');
        $found = [];

        foreach ($query->get() as $row) {
            $found[$row->dimension] = new Numbers(array_map(intval(...), array_diff_key((array) $row, ['dimension' => 1])));
        }

        foreach ($this->live($period) as $row) {
            if ($scope->allows($row)) {
                $at = match ($dimension) {
                    'all' => 'all',
                    'date' => $row['date'],
                    'month' => substr($row['date'], 0, 7),
                    default => $row[$dimension] ?? 0,
                };
                $found[$at] = ($found[$at] ?? new Numbers)->plus(new Numbers($row['counts']));
            }
        }

        ksort($found);

        return $found;
    }

    /** @return list<array{date: string, user_id: int|null, source_id: int|null, project_id: int|null, counts: array<string, int>}> */
    private function live(Period $period): array
    {
        $rows = [];

        foreach ($this->notCounted($period) as $gap) {
            $key = "metrics:{$gap->from->toDateString()}:{$gap->to->toDateString()}";
            $rows = [...$rows, ...Cache::remember($key, self::LIVE_SECONDS, fn () => app(MetricRows::class)->count($gap))];
        }

        return $rows;
    }

    /** @return list<Period> runs of days that are not in daily_metrics: today, and days before the first nightly run */
    private function notCounted(Period $period): array
    {
        $counted = DB::table('metric_days')->whereBetween('date', [$period->from->toDateString(), $period->to->toDateString()])->where('date', '<', today()->toDateString())->pluck('date')->flip();
        $gaps = [];
        $start = null;

        for ($day = $period->from; $day->lte($period->to->addDay()); $day = $day->addDay()) {
            $missing = $day->lte($period->to) && ! $counted->has($day->toDateString());

            if ($missing) {
                $start ??= $day;
            } elseif ($start instanceof CarbonImmutable) {
                $gaps[] = new Period($start, $day->subDay());
                $start = null;
            }
        }

        return $gaps;
    }
}

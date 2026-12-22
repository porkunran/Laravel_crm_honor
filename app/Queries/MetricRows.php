<?php

namespace App\Queries;

use App\Domain\Reports\Period;
use App\Domain\Reports\ReportScope;
use App\Enums\Measure;

/** Counts the records of some days, per day, person, source and project: the rows of daily_metrics. */
final class MetricRows
{
    /** @return list<array{date: string, user_id: int|null, source_id: int|null, project_id: int|null, counts: array<string, int>}> */
    public function count(Period $period): array
    {
        $rows = [];

        foreach (Measure::cases() as $measure) {
            $records = MeasuredRecords::of($measure);
            $found = $records->within(ReportScope::company(), $period)->toBase()->select([])
                ->selectRaw("date({$records->at}) as day, {$records->user} as user_id, leads.source_id as source_id, {$records->project} as project_id, sum({$records->value}) as total")
                ->groupByRaw('1, 2, 3, 4')->get();

            foreach ($found as $row) {
                $key = "{$row->day}:{$row->user_id}:{$row->source_id}:{$row->project_id}";
                $rows[$key] ??= ['date' => (string) $row->day, 'user_id' => self::id($row->user_id), 'source_id' => self::id($row->source_id), 'project_id' => self::id($row->project_id), 'counts' => []];
                $rows[$key]['counts'][$measure->value] = (int) $row->total;
            }
        }

        return array_values($rows);
    }

    private static function id(mixed $id): ?int
    {
        return $id === null ? null : (int) $id;
    }
}

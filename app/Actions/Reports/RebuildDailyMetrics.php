<?php

namespace App\Actions\Reports;

use App\Domain\Reports\Period;
use App\Enums\Measure;
use App\Models\Lead;
use App\Queries\MeasuredRecords;
use App\Queries\MetricRows;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Fills daily_metrics for past days; today is counted live. Every night all days are counted again, so nothing can drift.
 * In between, the days whose records changed (a lead reassigned, a result entered late) are redone every few minutes.
 */
class RebuildDailyMetrics
{
    public function __construct(private readonly MetricRows $rows) {}

    public function handle(): void
    {
        $first = $this->firstDay();
        $yesterday = CarbonImmutable::yesterday();

        for ($from = $first; $from->lte($yesterday); $from = $from->addMonthNoOverflow()->startOfMonth()) {
            $this->rebuild(new Period($from, $from->endOfMonth()->startOfDay()->min($yesterday)));
        }
    }

    /** Past days with a record that changed since the day was last counted. */
    public function changedDays(): void
    {
        $days = collect();

        foreach ([Measure::Leads, Measure::Contacted, Measure::Won, Measure::VisitsPlanned, Measure::VisitsDone, Measure::Bookings, Measure::Cancellations, Measure::FollowUpsDue] as $measure) {
            $records = MeasuredRecords::of($measure);
            $table = $records->query->getModel()->getTable();

            // Also deleted records, and any status: what matters is that the day may count differently now.
            $query = DB::table($table)->when($table !== 'leads', fn ($query) => $query->join('leads', 'leads.id', '=', "{$table}.lead_id"))
                ->join('metric_days', 'metric_days.date', '=', DB::raw("date({$records->at})"))
                ->where(fn ($query) => $query->whereColumn("{$table}.updated_at", '>=', 'metric_days.rebuilt_at')->orWhereColumn('leads.updated_at', '>=', 'metric_days.rebuilt_at')
                    // Nobody touched the lead, but its time to be contacted ran out.
                    ->when($measure === Measure::Leads, fn ($query) => $query->orWhere(fn ($query) => $query->whereNull('leads.first_contacted_at')->where('leads.first_response_due_at', '<=', now())->whereColumn('leads.first_response_due_at', '>=', 'metric_days.rebuilt_at'))));

            $days = $days->merge($query->distinct()->pluck('metric_days.date'));
        }

        foreach ($days->unique() as $day) {
            $this->rebuild(Period::day(CarbonImmutable::parse((string) $day)));
        }
    }

    private function rebuild(Period $period): void
    {
        $started = now();
        $empty = array_fill_keys(array_column(Measure::cases(), 'value'), 0);

        DB::transaction(function () use ($period, $started, $empty) {
            $range = [$period->from->toDateString(), $period->to->toDateString()];
            $rows = array_map(fn (array $row) => ['date' => $row['date'], 'user_id' => $row['user_id'], 'source_id' => $row['source_id'], 'project_id' => $row['project_id']] + array_replace($empty, $row['counts']), $this->rows->count($period));
            $days = array_map(fn (int $offset) => ['date' => $period->from->addDays($offset)->toDateString(), 'rebuilt_at' => $started], range(0, $period->days() - 1));

            DB::table('daily_metrics')->whereBetween('date', $range)->delete();

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('daily_metrics')->insert($chunk);
            }

            DB::table('metric_days')->upsert($days, ['date'], ['rebuilt_at']);
        });
    }

    /** An imported booking can be older than its lead. */
    private function firstDay(): CarbonImmutable
    {
        $first = collect([Lead::query()->min('created_at'), DB::table('bookings')->min('booked_on'), DB::table('site_visits')->min('scheduled_at')])->filter()->min();

        return $first ? CarbonImmutable::parse((string) $first)->startOfDay() : CarbonImmutable::today();
    }
}

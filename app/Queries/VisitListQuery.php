<?php

namespace App\Queries;

use App\Enums\VisitStatus;
use App\Models\SiteVisit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Site visits of one month, for the calendar, the table and the export. */
final class VisitListQuery
{
    /** @return Builder<SiteVisit> */
    public function between(User $viewer, CarbonImmutable $from, CarbonImmutable $to, ?int $projectId = null, ?int $personId = null): Builder
    {
        return SiteVisit::query()->visibleTo($viewer)->whereBetween('scheduled_at', [$from->startOfDay(), $to->endOfDay()])
            ->when($projectId, fn (Builder $query, int $id) => $query->where('project_id', $id))
            ->when($personId, fn (Builder $query, int $id) => $query->where('assigned_to', $id))
            ->with(['customer', 'project', 'assignee', 'feedback'])->orderBy('scheduled_at')->orderBy('id');
    }

    /** @return array{upcoming: int, waiting: int, done: int, no_show: int, cancelled: int, rate: int|null} rate is visits that took place, out of those that should have */
    public function summary(User $viewer, CarbonImmutable $month, ?int $projectId = null, ?int $personId = null): array
    {
        $counts = $this->between($viewer, $month->startOfMonth(), $month->endOfMonth(), $projectId, $personId)->withoutEagerLoads()->reorder()->toBase()
            ->selectRaw("case when status = 'scheduled' and scheduled_at < ? then 'waiting' else status end as state, count(*) as total", [now()])->groupBy('state')->pluck('total', 'state')->map(fn (mixed $total) => (int) $total);
        $done = $counts->get(VisitStatus::Done->value, 0);
        $missed = $counts->get(VisitStatus::NoShow->value, 0);

        return [
            'upcoming' => $counts->get(VisitStatus::Scheduled->value, 0), 'waiting' => $counts->get('waiting', 0), 'done' => $done, 'no_show' => $missed, 'cancelled' => $counts->get(VisitStatus::Cancelled->value, 0),
            'rate' => $done + $missed ? (int) round(100 * $done / ($done + $missed)) : null,
        ];
    }

    /** @return Builder<SiteVisit> visits whose time has passed without anyone saying what happened */
    public function needingFeedback(User $viewer): Builder
    {
        return SiteVisit::query()->visibleTo($viewer)->where('status', VisitStatus::Scheduled)->where('scheduled_at', '<', now())->orderBy('scheduled_at');
    }

    /** @return Collection<int, SiteVisit> */
    public function overdue(User $viewer): Collection
    {
        return $this->needingFeedback($viewer)->with(['customer', 'project', 'assignee', 'feedback'])->limit(50)->get();
    }
}

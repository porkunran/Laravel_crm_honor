<?php

namespace App\Queries;

use App\Enums\FollowUpStatus;
use App\Models\FollowUp;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;

/** Follow-ups by day for the Follow-ups page and Home. */
final class FollowUpAgenda
{
    private const LIMIT = 200;

    /** @return Collection<int, FollowUp> everything late, oldest first */
    public function overdue(User $viewer, ?int $personId = null): Collection
    {
        return $this->open($viewer, $personId)->where('due_at', '<', now())->orderBy('due_at')->limit(self::LIMIT)->get();
    }

    /** @return Collection<int, FollowUp> still ahead in this period */
    public function due(User $viewer, CarbonImmutable $from, CarbonImmutable $to, ?int $personId = null): Collection
    {
        return $this->open($viewer, $personId)->whereBetween('due_at', [$from->max(now()), $to])->orderBy('due_at')->limit(self::LIMIT)->get();
    }

    /** @return BaseCollection<string, Collection<int, FollowUp>> the first few of each day (Y-m-d), late ones included */
    public function calendar(User $viewer, CarbonImmutable $from, CarbonImmutable $to, ?int $personId = null, int $aDay = 3): BaseCollection
    {
        // Numbered in the database, so a month with thousands of follow-ups loads only what is shown.
        $numbered = $this->open($viewer, $personId)->withoutEagerLoads()->whereBetween('due_at', [$from, $to])->toBase()->selectRaw('id, row_number() over (partition by date(due_at) order by due_at, id) as place');
        $ids = DB::query()->fromSub($numbered, 'numbered')->where('place', '<=', $aDay)->pluck('id');

        return FollowUp::query()->whereKey($ids)->with('customer')->orderBy('due_at')->orderBy('id')->get()->groupBy(fn (FollowUp $followUp) => $followUp->due_at->toDateString());
    }

    /** @return Collection<int, FollowUp> */
    public function done(User $viewer, CarbonImmutable $day, ?int $personId = null): Collection
    {
        return $this->base($viewer, $personId)->where('status', FollowUpStatus::Done)
            ->whereBetween('closed_at', [$day->startOfDay(), $day->endOfDay()])->orderByDesc('closed_at')->limit(self::LIMIT)->get();
    }

    /** @return array<string, int> open follow-ups per date (Y-m-d) */
    public function countsByDay(User $viewer, CarbonImmutable $from, CarbonImmutable $to, ?int $personId = null): array
    {
        return $this->open($viewer, $personId)->withoutEagerLoads()->whereBetween('due_at', [$from, $to])
            ->selectRaw('date(due_at) as day, count(*) as total')->groupBy('day')->toBase()->pluck('total', 'day')->map(fn (mixed $total) => (int) $total)->all();
    }

    /** @return Builder<FollowUp> */
    private function open(User $viewer, ?int $personId): Builder
    {
        return $this->base($viewer, $personId)->where('status', FollowUpStatus::Open);
    }

    /** @return Builder<FollowUp> */
    private function base(User $viewer, ?int $personId): Builder
    {
        return FollowUp::query()->visibleTo($viewer)->when($personId, fn (Builder $query) => $query->where('assigned_to', $personId))
            ->with(['customer', 'lead.project', 'assignee']);
    }
}

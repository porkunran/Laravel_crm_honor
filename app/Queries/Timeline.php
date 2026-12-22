<?php

namespace App\Queries;

use App\Enums\TimelineFilter;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** A customer's history, newest first, for one lead or all of them. */
final class Timeline
{
    /** @return Collection<int, Activity> one more than $limit when there is more to show */
    public function get(Customer|Lead $of, TimelineFilter $filter, int $limit): Collection
    {
        return Activity::query()
            ->when($of instanceof Lead, fn (Builder $query) => $query->where('lead_id', $of->id), fn (Builder $query) => $query->where('customer_id', $of->id))
            ->when($filter->types(), fn (Builder $query, array $types) => $query->whereIn('type', $types))
            ->with(['user', 'lead.project'])
            ->orderByDesc('occurred_at')->orderByDesc('id')
            ->limit($limit + 1)->get();
    }
}

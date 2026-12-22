<?php

namespace App\Queries;

use App\Enums\MatchStatus;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\ProjectMatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Matches as people work on them: one row per customer and project, with the best score. */
final class MatchInbox
{
    /** Days a match may wait before it counts as late. */
    public const WAIT_DAYS = 2;

    public const SHOW = ['new' => 'To contact', 'check' => 'No reply yet', 'contacted' => 'Contacted', 'converted' => 'New leads', 'dismissed' => 'Dismissed'];

    /** @return Builder<ProjectMatch> best score first */
    public function get(User $viewer, string $show = 'new', ?int $projectId = null, ?int $ownerId = null): Builder
    {
        $query = $this->scoped($viewer, $projectId, $ownerId);
        $this->narrow($query, $show);

        return $query->bestPerCustomer()
            ->with(['customer.owner', 'customer.leads' => fn ($query) => $query->with(['project', 'stage', 'lostReason', 'disqualifyReason'])->latest('id'), 'requirement.localities', 'configuration.propertyType', 'configuration.project.locality', 'project', 'dismissReason'])
            ->orderByDesc('score')->orderBy('id');
    }

    /** @return array<string, int> customers per tab */
    public function counts(User $viewer, ?int $projectId = null, ?int $ownerId = null): array
    {
        $counts = [];

        foreach (array_keys(self::SHOW) as $show) {
            $query = $this->scoped($viewer, $projectId, $ownerId);
            $this->narrow($query, $show);
            $counts[$show] = self::people($query);
        }

        return $counts;
    }

    /**
     * What to pop up: this person's own customers, once the alert has gone out, until they close it.
     *
     * @return Builder<ProjectMatch>
     */
    public function unseen(User $owner): Builder
    {
        return ProjectMatch::query()->waiting()->whereNotNull('notified_at')->whereNull('seen_at')
            ->where(fn (Builder $query) => $query->whereNull('snoozed_until')->orWhere('snoozed_until', '<=', now()))
            ->whereIn('customer_id', Customer::query()->where('owner_id', $owner->id)->select('id'));
    }

    /** @return array{matched: int, contacted: int, converted: int, booked: int, waiting: int, late: int} customers, from match to booking */
    public function funnel(User $viewer, int $projectId): array
    {
        $matches = fn (): Builder => $this->scoped($viewer, $projectId, null);

        return [
            'matched' => self::people($matches()),
            'contacted' => self::people($matches()->where(fn (Builder $query) => $query->whereNotNull('contacted_at')->orWhere('status', MatchStatus::Converted))),
            'converted' => self::people($matches()->where('status', MatchStatus::Converted)),
            'booked' => self::people($matches()->whereIn('converted_lead_id', Lead::query()->whereHas('booking', fn (Builder $query) => $query->whereNull('cancelled_at'))->select('id'))),
            'waiting' => self::people($matches()->waiting()),
            'late' => self::people($matches()->waiting()->where('created_at', '<', now()->subDays(self::WAIT_DAYS))),
        ];
    }

    /** @param  Builder<ProjectMatch>  $query */
    private function narrow(Builder $query, string $show): void
    {
        match ($show) {
            'new' => $query->waiting(),
            'check' => $query->where('status', MatchStatus::Contacted)->where('remind_at', '<=', now()),
            default => $query->where('status', MatchStatus::tryFrom($show) ?? MatchStatus::New),
        };
    }

    /** @return Builder<ProjectMatch> */
    private function scoped(User $viewer, ?int $projectId, ?int $ownerId): Builder
    {
        return ProjectMatch::query()->visibleTo($viewer)
            ->when($projectId, fn (Builder $query, int $id) => $query->where('project_id', $id))
            ->when($ownerId, fn (Builder $query, int $id) => $query->whereIn('customer_id', Customer::query()->where('owner_id', $id)->select('id')));
    }

    /** @param  Builder<ProjectMatch>  $query */
    private static function people(Builder $query): int
    {
        return (int) $query->toBase()->selectRaw('count(distinct customer_id, project_id) as total')->value('total');
    }
}

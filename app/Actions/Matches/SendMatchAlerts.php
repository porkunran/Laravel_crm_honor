<?php

namespace App\Actions\Matches;

use App\Domain\Leads\ManagerResolver;
use App\Enums\AlertKind;
use App\Enums\MatchStatus;
use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectMatch;
use App\Models\User;
use App\Notifications\LeadAlert;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Runs every minute. A project or an Excel file often brings many matches at once, so an owner gets one alert
 * per project for all of them. Each pair of needs and unit type is stamped, and is never alerted twice.
 */
class SendMatchAlerts
{
    /** Wait until no more are coming in, but not for ever. */
    private const SETTLE_SECONDS = 50;

    private const LONGEST_WAIT_MINUTES = 15;

    public function __construct(private readonly ManagerResolver $managers) {}

    public function handle(): void
    {
        $this->newMatches();
        $this->noReply();
    }

    /** Counted and stamped in the database: after a big import there can be a hundred thousand of them. */
    private function newMatches(): void
    {
        $groups = ProjectMatch::query()->waiting()->whereNull('notified_at')->join('customers', 'customers.id', '=', 'customer_project_matches.customer_id')->toBase()
            ->groupBy('customer_project_matches.project_id', 'customers.owner_id')
            ->havingRaw('max(customer_project_matches.updated_at) < ? or min(customer_project_matches.updated_at) < ?', [now()->subSeconds(self::SETTLE_SECONDS), now()->subMinutes(self::LONGEST_WAIT_MINUTES)])
            ->get(['customer_project_matches.project_id', 'customers.owner_id']);

        foreach ($groups as $group) {
            DB::transaction(function () use ($group) {
                $now = now()->startOfSecond();
                $matches = ProjectMatch::query()->where('project_id', $group->project_id)->whereIn('customer_id', Customer::withTrashed()->where('owner_id', $group->owner_id)->select('id'));
                $matches->clone()->waiting()->whereNull('notified_at')->update(['notified_at' => $now]);

                $this->recipient($group->owner_id ? User::withTrashed()->find($group->owner_id) : null)?->notify($this->alert(Project::withTrashed()->findOrFail($group->project_id), $matches->where('notified_at', $now)));
            });
        }
    }

    private function noReply(): void
    {
        ProjectMatch::query()->where('status', MatchStatus::Contacted)->where('remind_at', '<=', now())->whereNull('reminded_at')
            ->whereHas('customer', fn (Builder $query) => $query->whereNull('do_not_contact_at'))->with(['customer.owner', 'project'])->bestPerCustomer()->get()
            ->each(function (ProjectMatch $match) {
                DB::transaction(function () use ($match) {
                    $match->together()->where('status', MatchStatus::Contacted)->update(['reminded_at' => now()]);
                    $this->recipient($match->customer->owner)?->notify(new LeadAlert(AlertKind::MatchNoReply, "No reply yet: {$match->customer->name}", "You sent them {$match->project->name} on {$match->contacted_at?->format('d/m/Y')}. Call them, or make a lead if they are interested.", route('matches', ['show' => 'check'], absolute: false)));
                });
            });
    }

    /** The customer's owner; their manager when they no longer use the CRM; nobody when the customer has no owner (managers see it in the inbox). */
    private function recipient(?User $owner): ?User
    {
        return $owner === null || $owner->is_active ? $owner : $this->managers->for($owner);
    }

    /** @param  Builder<ProjectMatch>  $matches */
    private function alert(Project $project, Builder $matches): LeadAlert
    {
        $total = $matches->clone()->distinct()->count('customer_id');
        $best = $matches->toBase()->groupBy('customer_id')->selectRaw('customer_id, max(score) as score')->orderByDesc('score')->orderBy('customer_id')->limit(3)->pluck('score', 'customer_id');
        $names = Customer::withTrashed()->whereKey($best->keys())->pluck('name', 'id');
        $list = $best->keys()->map(fn (int $id) => $names[$id])->implode(', ');

        return new LeadAlert(AlertKind::Matches,
            $total === 1 ? "{$project->name} fits {$list}" : "{$project->name} fits {$total} of your customers",
            $total === 1 ? "Best score {$best->max()} of 100" : $list.($total > 3 ? ' and '.($total - 3).' more' : '')." · best score {$best->max()}",
            route('matches', ['project' => $project->id], absolute: false));
    }
}

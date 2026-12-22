<?php

namespace App\Actions\Matches;

use App\Domain\Leads\ManagerResolver;
use App\Enums\AlertKind;
use App\Enums\MatchStatus;
use App\Models\Project;
use App\Models\ProjectMatch;
use App\Models\User;
use App\Notifications\LeadAlert;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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

    private function newMatches(): void
    {
        ProjectMatch::query()->waiting()->whereNull('notified_at')->with(['customer.owner', 'project'])->get()
            ->groupBy(fn (ProjectMatch $match) => "{$match->project_id}:{$match->customer->owner_id}")
            ->filter(fn (Collection $matches) => $matches->max('updated_at')->lt(now()->subSeconds(self::SETTLE_SECONDS)) || $matches->min('updated_at')->lt(now()->subMinutes(self::LONGEST_WAIT_MINUTES)))
            ->each(function (Collection $matches) {
                DB::transaction(function () use ($matches) {
                    ProjectMatch::query()->whereKey($matches->modelKeys())->update(['notified_at' => now()]);
                    $this->recipient($matches->first())?->notify($this->alert($matches->first()->project, $matches));
                });
            });
    }

    private function noReply(): void
    {
        ProjectMatch::query()->where('status', MatchStatus::Contacted)->where('remind_at', '<=', now())->whereNull('reminded_at')
            ->whereHas('customer', fn (Builder $query) => $query->whereNull('do_not_contact_at'))->with(['customer.owner', 'project'])->bestPerCustomer()->get()
            ->each(function (ProjectMatch $match) {
                DB::transaction(function () use ($match) {
                    $match->together()->where('status', MatchStatus::Contacted)->update(['reminded_at' => now()]);
                    $this->recipient($match)?->notify(new LeadAlert(AlertKind::MatchNoReply, "No reply yet: {$match->customer->name}", "You sent them {$match->project->name} on {$match->contacted_at?->format('d/m/Y')}. Call them, or make a lead if they are interested.", route('matches', ['show' => 'check'], absolute: false)));
                });
            });
    }

    /** The customer's owner; their manager when they no longer use the CRM; nobody when the customer has no owner (managers see it in the inbox). */
    private function recipient(ProjectMatch $match): ?User
    {
        $owner = $match->customer->owner;

        return $owner === null || $owner->is_active ? $owner : $this->managers->for($owner);
    }

    /** @param  Collection<int, ProjectMatch>  $matches */
    private function alert(Project $project, Collection $matches): LeadAlert
    {
        $names = $matches->sortByDesc('score')->map(fn (ProjectMatch $match) => $match->customer->name)->unique()->values();
        $more = $names->count() - 3;

        return new LeadAlert(AlertKind::Matches,
            $names->count() === 1 ? "{$project->name} fits {$names[0]}" : "{$project->name} fits {$names->count()} of your customers",
            ($names->count() === 1 ? 'Best score '.$matches->max('score').' of 100' : $names->take(3)->implode(', ').($more > 0 ? " and {$more} more" : '').' · best score '.$matches->max('score')),
            route('matches', ['project' => $project->id], absolute: false));
    }
}

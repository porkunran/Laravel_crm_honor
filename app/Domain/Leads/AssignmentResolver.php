<?php

namespace App\Domain\Leads;

use App\Enums\AssignmentRule;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Who gets a new lead: the customer's owner, then the project's team, then the next executive in turn. */
final class AssignmentResolver
{
    public function resolve(?Customer $customer, ?Project $project): Assignment
    {
        $owner = $customer?->owner_id ? User::query()->whereKey($customer->owner_id)->where('is_active', true)->first() : null;

        if ($owner) {
            return new Assignment($owner, AssignmentRule::CustomerOwner);
        }

        if ($project && $member = $this->nextInTurn(User::query()->whereIn('id', $project->team()->select('users.id')))) {
            return new Assignment($member, AssignmentRule::ProjectTeam);
        }

        $next = $this->nextInTurn(User::query()->role(RoleName::Executive->value));

        return new Assignment($next, $next ? AssignmentRule::RoundRobin : AssignmentRule::Nobody);
    }

    /** @param  Builder<User>  $people */
    private function nextInTurn(Builder $people): ?User
    {
        // Whoever has waited longest; someone who never got a lead (null) sorts first.
        return $people->where('is_active', true)->where('takes_new_leads', true)->orderBy('last_assigned_at')->orderBy('id')->first();
    }
}

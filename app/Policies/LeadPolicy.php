<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Lead;
use App\Models\User;

/** Reading follows the customer; acting follows the lead's owner. */
class LeadPolicy
{
    public function viewAny(User $actor): bool
    {
        return true;
    }

    /** Working any lead of a customer opens all of their history, read-only. */
    public function view(User $actor, Lead $lead): bool
    {
        return $actor->can('view', $lead->customer);
    }

    public function create(User $actor): bool
    {
        return true;
    }

    /** Acting on a lead: its owner, their manager, or an admin. */
    public function update(User $actor, Lead $lead): bool
    {
        return Lead::query()->visibleTo($actor)->whereKey($lead->id)->exists();
    }

    public function assign(User $actor, Lead $lead): bool
    {
        return $actor->can(PermissionName::ViewTeam->value) && $this->update($actor, $lead);
    }

    /** Open the bulk move. Which leads and people can be chosen is limited to the team. */
    public function reassign(User $actor): bool
    {
        return $actor->can(PermissionName::ViewTeam->value);
    }

    /** Leads are closed, never deleted. */
    public function delete(User $actor, Lead $lead): bool
    {
        return false;
    }
}

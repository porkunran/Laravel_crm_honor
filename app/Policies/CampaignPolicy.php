<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Campaign;
use App\Models\User;

/** What marketing costs is for admins. */
class CampaignPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::ManageMarketing->value);
    }

    public function view(User $actor, Campaign $campaign): bool
    {
        return $actor->can(PermissionName::ManageMarketing->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::ManageMarketing->value);
    }

    public function update(User $actor, Campaign $campaign): bool
    {
        return $actor->can(PermissionName::ManageMarketing->value);
    }

    /** Leads and spend point to it, so a campaign gets an end date instead. */
    public function delete(User $actor, Campaign $campaign): bool
    {
        return false;
    }
}

<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\CampaignSpend;
use App\Models\User;

/** Spend is entered for the whole month at once, by admins. */
class CampaignSpendPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::ManageMarketing->value);
    }

    public function view(User $actor, CampaignSpend $spend): bool
    {
        return $actor->can(PermissionName::ManageMarketing->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::ManageMarketing->value);
    }

    public function update(User $actor, CampaignSpend $spend): bool
    {
        return $actor->can(PermissionName::ManageMarketing->value);
    }

    public function delete(User $actor, CampaignSpend $spend): bool
    {
        return $actor->can(PermissionName::ManageMarketing->value);
    }
}

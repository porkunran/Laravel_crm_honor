<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\PartnerCommission;
use App\Models\User;

class PartnerCommissionPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::ManagePartners->value);
    }

    public function view(User $actor, PartnerCommission $commission): bool
    {
        return $actor->can(PermissionName::ManagePartners->value) && $actor->can('view', $commission->booking);
    }

    /** Approve and mark paid. */
    public function update(User $actor, PartnerCommission $commission): bool
    {
        return $actor->can(PermissionName::ApproveCommissions->value);
    }

    public function delete(User $actor, PartnerCommission $commission): bool
    {
        return false;
    }
}

<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\ChannelPartner;
use App\Models\User;

class ChannelPartnerPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::ManagePartners->value);
    }

    public function view(User $actor, ChannelPartner $partner): bool
    {
        return $actor->can(PermissionName::ManagePartners->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::ManagePartners->value);
    }

    public function update(User $actor, ChannelPartner $partner): bool
    {
        return $actor->can(PermissionName::ManagePartners->value);
    }

    /** Commission terms decide money, so only admins set them. */
    public function setRates(User $actor, ChannelPartner $partner): bool
    {
        return $actor->can(PermissionName::ApproveCommissions->value);
    }

    /** Brokers are made inactive, never deleted. */
    public function delete(User $actor, ChannelPartner $partner): bool
    {
        return false;
    }
}

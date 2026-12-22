<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\ChannelPartnerRate;
use App\Models\User;

class ChannelPartnerRatePolicy
{
    public function view(User $actor, ChannelPartnerRate $rate): bool
    {
        return $actor->can(PermissionName::ManagePartners->value);
    }

    public function update(User $actor, ChannelPartnerRate $rate): bool
    {
        return $actor->can(PermissionName::ApproveCommissions->value);
    }
}

<?php

namespace App\Policies;

use App\Models\PartnerClaim;
use App\Models\User;

class PartnerClaimPolicy
{
    public function view(User $actor, PartnerClaim $claim): bool
    {
        return $actor->can('view', $claim->lead);
    }

    /** Accept or refuse: the manager of the lead. */
    public function update(User $actor, PartnerClaim $claim): bool
    {
        return $actor->can('assign', $claim->lead);
    }
}

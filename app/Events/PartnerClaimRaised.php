<?php

namespace App\Events;

use App\Models\PartnerClaim;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A broker claims a customer who already has a lead without a broker: a manager decides. */
class PartnerClaimRaised implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly PartnerClaim $claim, public readonly ?User $actor) {}
}

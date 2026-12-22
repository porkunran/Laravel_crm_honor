<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Unit;
use App\Models\User;

class UnitPolicy extends ProjectRecordPolicy
{
    /** Give a blocked unit back: whoever works the lead it is held for, or a project admin. */
    public function release(User $actor, Unit $unit): bool
    {
        return $actor->can(PermissionName::ManageProjects->value) || ($unit->blockedLead && $actor->can('update', $unit->blockedLead));
    }

    /** Holding a unit for more than 48 hours is a manager's decision. */
    public function extendBlock(User $actor, Unit $unit): bool
    {
        return $actor->can(PermissionName::ViewTeam->value) && $this->release($actor, $unit);
    }
}

<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\SiteVisit;
use App\Models\User;

class SiteVisitPolicy
{
    public function viewAny(User $actor): bool
    {
        return true;
    }

    public function view(User $actor, SiteVisit $visit): bool
    {
        return $actor->can('view', $visit->customer);
    }

    /** Move, confirm, check in, close: whoever works the lead. */
    public function update(User $actor, SiteVisit $visit): bool
    {
        return $actor->can('update', $visit->lead);
    }

    /** Executives never export. */
    public function export(User $actor): bool
    {
        return $actor->can(PermissionName::ViewTeam->value);
    }

    public function delete(User $actor, SiteVisit $visit): bool
    {
        return false;
    }
}

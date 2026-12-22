<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VisitFeedback;

class VisitFeedbackPolicy
{
    public function view(User $actor, VisitFeedback $feedback): bool
    {
        return $actor->can('view', $feedback->visit);
    }

    public function update(User $actor, VisitFeedback $feedback): bool
    {
        return false;
    }
}

<?php

namespace App\Actions\Matches;

use App\Domain\Support\WorkingHours;
use App\Models\User;
use App\Queries\MatchInbox;
use Carbon\CarbonImmutable;

/** Closes the pop-up for one project: for good, or until work starts tomorrow. The matches stay in the inbox. */
class HideMatchPopup
{
    public function __construct(private readonly MatchInbox $inbox, private readonly WorkingHours $hours) {}

    public function handle(User $actor, int $projectId, bool $untilTomorrow = false): void
    {
        $this->inbox->unseen($actor)->where('project_id', $projectId)
            ->update($untilTomorrow ? ['snoozed_until' => $this->hours->opens(CarbonImmutable::tomorrow())] : ['seen_at' => now(), 'snoozed_until' => null]);
    }
}

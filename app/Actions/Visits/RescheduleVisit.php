<?php

namespace App\Actions\Visits;

use App\Actions\FollowUps\RescheduleFollowUp;
use App\Domain\Visits\VisitLock;
use App\Models\SiteVisit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Moves a visit to another time. The next action moves with it, and reminders start again. */
class RescheduleVisit
{
    public function __construct(private readonly RescheduleFollowUp $reschedule) {}

    public function handle(SiteVisit $visit, CarbonImmutable $at, User $actor, ?string $reason = null): SiteVisit
    {
        return DB::transaction(function () use ($visit, $at, $actor, $reason) {
            $visit = VisitLock::open($visit);

            if ($visit->checked_in_at) {
                throw ValidationException::withMessages(['next_date' => 'The customer has already arrived. Save the feedback instead.']);
            }

            $this->reschedule->handle($visit->followUp ?? throw ValidationException::withMessages(['visit' => 'This visit has no follow-up. Refresh the page.']), $at, $actor, $reason);

            return $visit->refresh();
        });
    }
}

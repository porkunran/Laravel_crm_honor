<?php

namespace App\Actions\Visits;

use App\Actions\Activities\LogActivity;
use App\Actions\FollowUps\SetNextAction;
use App\Domain\Leads\NextStep;
use App\Domain\Support\WorkingHours;
use App\Domain\Visits\VisitLock;
use App\Enums\ActivityType;
use App\Enums\FollowUpStatus;
use App\Enums\FollowUpType;
use App\Enums\VisitStatus;
use App\Events\VisitChanged;
use App\Models\SiteVisit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A visit that did not take place: the customer did not come, or it was called off. Either way
 * the lead gets a call to fix a new date, so it is never left without a next action.
 */
class EndVisitEarly
{
    public function __construct(private readonly SetNextAction $setNextAction, private readonly WorkingHours $hours, private readonly LogActivity $log) {}

    public function noShow(SiteVisit $visit, User $actor): SiteVisit
    {
        if ($visit->scheduled_at->isFuture()) {
            throw ValidationException::withMessages(['visit' => 'This visit has not started yet. Move or cancel it instead.']);
        }

        return $this->end($visit, VisitStatus::NoShow, null, 'Did not come for the visit', new NextStep(FollowUpType::Call, $this->hours->clamp(CarbonImmutable::now()->addHour()), 'Fix a new visit date (did not come)'), $actor);
    }

    public function cancel(SiteVisit $visit, string $reason, User $actor): SiteVisit
    {
        $visit = $this->end($visit, VisitStatus::Cancelled, trim($reason), 'Visit cancelled', new NextStep(FollowUpType::Call, CarbonImmutable::now()->addDay()->setTime(10, 0), 'Fix a new visit date'), $actor);

        if ($visit->scheduled_at->isFuture()) {
            event(new VisitChanged($visit, 'cancelled'));
        }

        return $visit;
    }

    private function end(SiteVisit $visit, VisitStatus $status, ?string $note, string $title, NextStep $next, User $actor): SiteVisit
    {
        return DB::transaction(function () use ($visit, $status, $note, $title, $next, $actor) {
            $visit = VisitLock::open($visit);

            if ($visit->checked_in_at) {
                throw ValidationException::withMessages(['visit' => 'The customer has already arrived. Save the feedback instead.']);
            }

            $visit->update(['status' => $status, 'closed_at' => now(), 'close_note' => $note]);
            $this->log->handle($visit->lead, ActivityType::Visit, "{$title}: {$visit->projectName()}", $actor, $note);
            $this->setNextAction->handle($visit->lead, $next, $actor, finishAs: FollowUpStatus::Cancelled);

            return $visit;
        });
    }
}

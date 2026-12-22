<?php

namespace App\Actions\Visits;

use App\Actions\Activities\LogActivity;
use App\Domain\Support\DateText;
use App\Domain\Visits\VisitLock;
use App\Enums\ActivityType;
use App\Models\SiteVisit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The customer has arrived. The phone's location is kept only if the executive allowed it. */
class CheckInVisit
{
    public function __construct(private readonly LogActivity $log) {}

    public function handle(SiteVisit $visit, User $actor, ?float $latitude = null, ?float $longitude = null): SiteVisit
    {
        return DB::transaction(function () use ($visit, $actor, $latitude, $longitude) {
            $visit = VisitLock::open($visit);

            if ($visit->checked_in_at) {
                return $visit;
            }

            if ($visit->scheduled_at->startOfDay()->isFuture()) {
                throw ValidationException::withMessages(['visit' => 'This visit is planned for '.DateText::day($visit->scheduled_at).'. Move it to today first.']);
            }

            $located = $latitude !== null && $longitude !== null && abs($latitude) <= 90 && abs($longitude) <= 180;
            $visit->update(['checked_in_at' => now(), 'check_in_latitude' => $located ? $latitude : null, 'check_in_longitude' => $located ? $longitude : null]);
            $this->log->handle($visit->lead, ActivityType::Visit, "Arrived for the visit: {$visit->projectName()}", $actor, $located ? 'Location recorded' : null);

            return $visit;
        });
    }
}

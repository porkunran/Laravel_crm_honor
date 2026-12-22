<?php

namespace App\Actions\Visits;

use App\Actions\Activities\LogActivity;
use App\Domain\Support\DateText;
use App\Domain\Visits\VisitLock;
use App\Enums\ActivityType;
use App\Models\SiteVisit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The customer said they are coming. */
class ConfirmVisit
{
    public function __construct(private readonly LogActivity $log) {}

    public function handle(SiteVisit $visit, User $actor): SiteVisit
    {
        return DB::transaction(function () use ($visit, $actor) {
            $visit = VisitLock::open($visit);

            if ($visit->confirmed_at === null) {
                $visit->update(['confirmed_at' => now()]);
                $this->log->handle($visit->lead, ActivityType::Visit, 'Visit confirmed by the customer', $actor, null, DateText::moment($visit->scheduled_at));
            }

            return $visit;
        });
    }
}

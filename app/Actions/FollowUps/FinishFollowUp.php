<?php

namespace App\Actions\FollowUps;

use App\Actions\Activities\LogActivity;
use App\Actions\Visits\TrackVisit;
use App\Enums\ActivityType;
use App\Enums\FollowUpStatus;
use App\Models\FollowUp;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Closes one follow-up row. It leaves the lead without a next action, so only Actions
 * that then set one, or close the lead, may use it.
 */
class FinishFollowUp
{
    private const WORDS = ['done' => 'Follow-up done', 'moved' => 'Follow-up moved', 'cancelled' => 'Follow-up cancelled'];

    public function __construct(private readonly LogActivity $log, private readonly TrackVisit $visits) {}

    public function handle(FollowUp $followUp, FollowUpStatus $status, User $actor, ?string $outcome = null): void
    {
        DB::transaction(function () use ($followUp, $status, $actor, $outcome) {
            $followUp->update(['status' => $status, 'closed_at' => now(), 'closed_by' => $actor->id, 'outcome' => $outcome]);
            $this->visits->ended($followUp, $status);

            $this->log->handle($followUp->lead, ActivityType::FollowUp, self::WORDS[$status->value].": {$followUp->title}", $actor, $outcome,
                meta: ['due_at' => $followUp->due_at->toIso8601String()]);
        });
    }
}

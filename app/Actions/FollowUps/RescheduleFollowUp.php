<?php

namespace App\Actions\FollowUps;

use App\Domain\Leads\LeadLock;
use App\Domain\Leads\NextStep;
use App\Enums\FollowUpStatus;
use App\Events\FollowUpMoved;
use App\Models\FollowUp;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Moves a follow-up to another time: this one closes as moved and a new one opens. */
class RescheduleFollowUp
{
    /** The manager hears about it when a follow-up has been moved this many times. */
    public const TELL_MANAGER_AT = 3;

    public function __construct(private readonly SetNextAction $setNextAction) {}

    public function handle(FollowUp $followUp, CarbonImmutable $dueAt, User $actor, ?string $reason = null): FollowUp
    {
        return DB::transaction(function () use ($followUp, $dueAt, $actor, $reason) {
            $lead = LeadLock::open($followUp->lead);
            $followUp = FollowUp::query()->lockForUpdate()->findOrFail($followUp->id);

            if ($followUp->status !== FollowUpStatus::Open) {
                throw ValidationException::withMessages(['next_date' => 'Someone already finished this follow-up. Refresh the page.']);
            }

            $new = $this->setNextAction->handle($lead, new NextStep($followUp->type, $dueAt, $followUp->title), $actor, $followUp->assignee, $reason, FollowUpStatus::Moved);

            event(new FollowUpMoved($new, $actor));

            return $new;
        });
    }
}

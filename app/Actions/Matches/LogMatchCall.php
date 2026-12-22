<?php

namespace App\Actions\Matches;

use App\Actions\Activities\LogActivity;
use App\Actions\Leads\LogCall;
use App\Domain\Leads\NextStep;
use App\Domain\Support\MasterData;
use App\Enums\ActivityType;
use App\Enums\MatchStatus;
use App\Models\Lead;
use App\Models\MasterDataOption;
use App\Models\ProjectMatch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A call to a past customer about a project that fits. Showing interest (a visit, a callback or a later date) opens
 * the linked lead, with the call and its next follow-up on it. Any other outcome stays on the customer's timeline.
 */
class LogMatchCall
{
    /** Outcomes that show interest. Each needs a next follow-up, and only a lead can hold one. */
    public const INTERESTED = ['call_outcome.visit_fixed', 'call_outcome.callback', 'call_outcome.future_prospect'];

    public function __construct(private readonly UpdateMatch $update, private readonly LogCall $logCall, private readonly LogActivity $log, private readonly MasterData $masterData) {}

    /** @return Lead|null the new lead, when the customer is interested */
    public function handle(ProjectMatch $match, MasterDataOption $outcome, User $actor, ?string $note = null, ?NextStep $next = null, ?MasterDataOption $dismissReason = null): ?Lead
    {
        if ($match->customer->do_not_contact_at) {
            throw ValidationException::withMessages(['outcome' => "{$match->customer->name} asked not to be contacted"]);
        }

        return DB::transaction(function () use ($match, $outcome, $actor, $note, $next, $dismissReason) {
            $key = (string) $outcome->system_key;

            if (in_array($key, self::INTERESTED, true)) {
                return $this->logCall->handle($this->update->convert($match, $actor), $outcome, $actor, $note, $next);
            }

            $this->log->handle($match->customer, ActivityType::Call, "Call about {$match->project->name}", $actor, $note, $outcome->label, ['outcome' => $key]);

            match ($key) {
                // Not reached: the match waits for the next try.
                'call_outcome.rnr' => null,
                'call_outcome.wrong_number' => $this->update->dismiss($match, $this->masterData->option('dismiss_reason.other'), $actor),
                'call_outcome.not_interested' => $this->update->dismiss($match, $dismissReason ?? throw ValidationException::withMessages(['reason_id' => 'Choose a reason']), $actor),
                default => $match->status === MatchStatus::New ? $this->update->contacted($match, $actor, log: false) : null,
            };

            return null;
        });
    }
}

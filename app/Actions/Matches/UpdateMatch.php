<?php

namespace App\Actions\Matches;

use App\Actions\Activities\LogActivity;
use App\Actions\Leads\AddLeadToAnotherProject;
use App\Actions\Leads\MarkContacted;
use App\Domain\Leads\LeadLock;
use App\Domain\Leads\NextStep;
use App\Domain\Support\Settings;
use App\Domain\Support\WorkingHours;
use App\Enums\ActivityType;
use App\Enums\FollowUpType;
use App\Enums\MatchStatus;
use App\Models\Lead;
use App\Models\MasterDataOption;
use App\Models\ProjectMatch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What was done about a match: the customer was contacted, it was dismissed, or it became a lead.
 * A customer is told about a project, not about each unit type, so all their matches for it change together.
 */
class UpdateMatch
{
    public function __construct(private readonly AddLeadToAnotherProject $addLead, private readonly MarkContacted $markContacted, private readonly LogActivity $log, private readonly WorkingHours $hours, private readonly Settings $settings) {}

    /** @param  bool  $log  false when the message itself goes on the timeline */
    public function contacted(ProjectMatch $match, User $actor, bool $log = true): ProjectMatch
    {
        return $this->change($match, [MatchStatus::New], ['status' => MatchStatus::Contacted, 'contacted_at' => now()->startOfSecond(), 'contacted_by' => $actor->id, 'remind_at' => $this->replyBy(), 'reminded_at' => null], $log ? 'Told about' : null, $actor);
    }

    /** The message could not be sent after all, so the match waits again. */
    public function notSent(ProjectMatch $match): void
    {
        $match->together()->where('status', MatchStatus::Contacted)->where('contacted_at', $match->contacted_at)->update(['status' => MatchStatus::New, 'contacted_at' => null, 'contacted_by' => null, 'remind_at' => null]);
    }

    public function dismiss(ProjectMatch $match, MasterDataOption $reason, User $actor): ProjectMatch
    {
        return $this->change($match, [MatchStatus::New, MatchStatus::Contacted], ['status' => MatchStatus::Dismissed, 'dismiss_reason_id' => $reason->id], "Match dismissed ({$reason->label}):", $actor);
    }

    /** Opens a linked lead for this project from the customer's latest one. Someone already contacted gets a follow-up in a few days, others a first call. */
    public function convert(ProjectMatch $match, User $actor): Lead
    {
        return DB::transaction(function () use ($match, $actor) {
            $match = $this->locked($match, [MatchStatus::New, MatchStatus::Contacted]);
            $latest = $match->customer->leads()->latest('id')->first() ?? throw ValidationException::withMessages(['match' => 'This customer has no earlier lead. Add a new lead for them instead.']);
            $wasContacted = $match->status === MatchStatus::Contacted;

            // The matches are marked as converted by KeepMatchesCurrent, as for any new lead.
            $lead = $this->addLead->handle($latest, $match->project, $actor, "Matched to {$match->project->name}, {$match->score} of 100", $wasContacted ? new NextStep(FollowUpType::Call, $this->replyBy(), "Follow up on {$match->project->name}") : null, $match->requirement);

            if ($wasContacted) {
                $this->markContacted->handle(LeadLock::open($lead), $actor);
            }

            return $lead->refresh();
        });
    }

    private function replyBy(): CarbonImmutable
    {
        return $this->hours->clamp(CarbonImmutable::now()->addDays($this->settings->integer('matching.reply_days')));
    }

    /**
     * @param  list<MatchStatus>  $from
     * @param  array<string, mixed>  $values
     */
    private function change(ProjectMatch $match, array $from, array $values, ?string $title, User $actor): ProjectMatch
    {
        return DB::transaction(function () use ($match, $from, $values, $title, $actor) {
            $match = $this->locked($match, $from);
            $match->together()->whereIn('status', $from)->update($values);

            if ($title) {
                $this->log->handle($match->customer, ActivityType::Details, "{$title} {$match->project->name}", $actor);
            }

            return $match->refresh();
        });
    }

    /** @param  list<MatchStatus>  $from */
    private function locked(ProjectMatch $match, array $from): ProjectMatch
    {
        $match = ProjectMatch::query()->lockForUpdate()->findOrFail($match->id);

        if (! in_array($match->status, $from, true)) {
            throw ValidationException::withMessages(['match' => "This match is already {$match->status->value}. Refresh the page."]);
        }

        return $match;
    }
}

<?php

namespace App\Actions\Matches;

use App\Actions\Activities\LogActivity;
use App\Actions\Leads\AddLeadToAnotherProject;
use App\Enums\ActivityType;
use App\Enums\MatchStatus;
use App\Models\Lead;
use App\Models\MasterDataOption;
use App\Models\ProjectMatch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What was done about a match: the customer was contacted, it was dismissed, or it became a lead. */
class UpdateMatch
{
    public function __construct(private readonly AddLeadToAnotherProject $addLead, private readonly LogActivity $log) {}

    public function contacted(ProjectMatch $match, User $actor): ProjectMatch
    {
        return $this->change($match, [MatchStatus::New], ['status' => MatchStatus::Contacted, 'contacted_at' => now(), 'contacted_by' => $actor->id], 'Told about', $actor);
    }

    public function dismiss(ProjectMatch $match, MasterDataOption $reason, User $actor): ProjectMatch
    {
        return $this->change($match, [MatchStatus::New, MatchStatus::Contacted], ['status' => MatchStatus::Dismissed, 'dismiss_reason_id' => $reason->id], "Match dismissed ({$reason->label}):", $actor);
    }

    /** Opens a linked lead for this project from the customer's latest one. */
    public function convert(ProjectMatch $match, User $actor): Lead
    {
        return DB::transaction(function () use ($match, $actor) {
            $latest = $match->customer->leads()->latest('id')->first() ?? throw ValidationException::withMessages(['match' => 'This customer has no earlier lead. Add a new lead for them instead.']);
            $lead = $this->addLead->handle($latest, $match->project, $actor);
            $this->change($match, [MatchStatus::New, MatchStatus::Contacted], ['status' => MatchStatus::Converted, 'converted_lead_id' => $lead->id], null, $actor);

            return $lead;
        });
    }

    /**
     * @param  list<MatchStatus>  $from
     * @param  array<string, mixed>  $values
     */
    private function change(ProjectMatch $match, array $from, array $values, ?string $title, User $actor): ProjectMatch
    {
        return DB::transaction(function () use ($match, $from, $values, $title, $actor) {
            $match = ProjectMatch::query()->lockForUpdate()->findOrFail($match->id);

            if (! in_array($match->status, $from, true)) {
                throw ValidationException::withMessages(['match' => "This match is already {$match->status->value}. Refresh the page."]);
            }

            $match->update($values);

            if ($title) {
                $this->log->handle($match->customer, ActivityType::Details, "{$title} {$match->project->name}", $actor);
            }

            return $match;
        });
    }
}

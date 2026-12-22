<?php

namespace App\Actions\Visits;

use App\Actions\FollowUps\SetNextAction;
use App\Actions\Leads\ChangeStage;
use App\Domain\Leads\LeadLock;
use App\Domain\Leads\NextStep;
use App\Domain\Support\DateText;
use App\Domain\Support\MasterData;
use App\Enums\FollowUpType;
use App\Enums\SystemStage;
use App\Models\Lead;
use App\Models\SiteVisit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Plans a site visit. It becomes the lead's next action and moves an earlier-stage lead to "Visit scheduled". */
class ScheduleVisit
{
    public function __construct(
        private readonly ChangeStage $changeStage,
        private readonly SetNextAction $setNextAction,
        private readonly TrackVisit $track,
        private readonly MasterData $masterData,
    ) {}

    /**
     * @param  array{project_id?: int|null, visitors?: int, pickup?: string, pickup_address?: string|null, note?: string|null}  $details
     * @param  list<int>  $alsoLeadIds  the customer's other open leads whose projects are seen on the same trip
     */
    public function handle(Lead $lead, CarbonImmutable $at, array $details, User $actor, array $alsoLeadIds = []): SiteVisit
    {
        return DB::transaction(function () use ($lead, $at, $details, $actor, $alsoLeadIds) {
            $visit = $this->plan($lead, $at, $details, $actor);

            foreach ($lead->customer->leads()->open()->visibleTo($actor)->whereKeyNot($lead->id)->whereKey($alsoLeadIds)->orderBy('id')->get() as $other) {
                $this->plan($other, $at, array_diff_key($details, ['project_id' => true]), $actor);
            }

            return $visit;
        });
    }

    /** @param  array<string, mixed>  $details */
    private function plan(Lead $lead, CarbonImmutable $at, array $details, User $actor): SiteVisit
    {
        $lead = LeadLock::open($lead);

        if ($open = $this->track->openFor($lead)) {
            throw ValidationException::withMessages(['visit' => "{$lead->customer->name} already has a visit planned for {$lead->projectName()}, ".DateText::moment($open->scheduled_at).'. Move that one instead.']);
        }

        if (in_array($lead->stage->system_meaning, [SystemStage::VisitDone, SystemStage::Negotiation], true)) {
            $this->setNextAction->handle($lead, new NextStep(FollowUpType::Visit, $at, 'Second site visit'), $actor);
        } else {
            $this->changeStage->handle($lead, $this->masterData->option('stage.visit_scheduled'), $actor, visitAt: $at);
        }

        $visit = $this->track->openFor($lead) ?? throw ValidationException::withMessages(['visit' => 'The visit could not be planned. Try again.']);
        $visit->update(array_filter($details, fn (mixed $value) => $value !== null && $value !== ''));

        return $visit;
    }
}

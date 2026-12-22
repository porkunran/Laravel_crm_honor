<?php

namespace App\Actions\Leads;

use App\Actions\Activities\LogActivity;
use App\Actions\FollowUps\SetNextAction;
use App\Domain\Leads\NextStep;
use App\Domain\Support\MasterData;
use App\Domain\Support\Settings;
use App\Domain\Support\WorkingHours;
use App\Enums\ActivityType;
use App\Enums\FollowUpType;
use App\Events\LeadCreated;
use App\Models\Customer;
use App\Models\CustomerRequirement;
use App\Models\Lead;
use App\Models\LeadStatusChange;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Opens one lead for a known customer: first event, owner, clock and next action. Used by CreateLead and AddLeadToAnotherProject. */
class OpenLead
{
    public function __construct(
        private readonly AssignLead $assign,
        private readonly SetNextAction $setNextAction,
        private readonly LogActivity $log,
        private readonly WorkingHours $hours,
        private readonly Settings $settings,
        private readonly MasterData $masterData,
    ) {}

    /**
     * @param  array{form_name?: string|null, campaign_id?: int|null, project_unknown?: bool}  $arrival  how an automatic lead came in
     * @param  bool  $inBulk  one of many from a file: no alert for each, and no first-response clock on an old list
     */
    public function handle(Customer $customer, ?int $projectId, int $sourceId, CustomerRequirement $requirement, ?string $message, ?NextStep $next, ?User $actor, ?Lead $previous = null, ?User $owner = null, ?string $title = null, array $arrival = [], bool $inBulk = false): Lead
    {
        return DB::transaction(function () use ($customer, $projectId, $sourceId, $requirement, $message, $next, $actor, $previous, $owner, $title, $arrival, $inBulk) {
            $now = CarbonImmutable::now();
            $stage = $this->masterData->option('stage.new');
            $dueAt = $this->hours->addMinutes($now, $this->settings->integer('leads.first_response_minutes'));

            $lead = Lead::create($arrival + [
                'customer_id' => $customer->id,
                'project_id' => $projectId,
                'requirement_id' => $requirement->id,
                'previous_lead_id' => $previous?->id,
                'source_id' => $sourceId,
                'created_by' => $actor?->id,
                'stage_id' => $stage->id,
                'message' => $message,
                'stage_changed_at' => $now,
                'first_response_due_at' => $inBulk ? null : $dueAt,
                'first_response_escalates_at' => $inBulk ? null : $this->hours->addMinutes($now, $this->settings->integer('leads.escalate_minutes')),
                'last_activity_at' => $now,
            ]);

            LeadStatusChange::create(['lead_id' => $lead->id, 'to_stage_id' => $stage->id, 'changed_by' => $actor?->id]);

            $this->log->handle($lead, ActivityType::Enquiry, $title ?? 'Enquiry: '.implode(' · ', array_filter([$lead->source->name, $lead->form_name, $lead->campaign?->name])), $actor,
                implode("\n", array_filter([$requirement->summary(), $message, $previous ? "Linked to earlier lead {$previous->code}." : null])), $previous ? 'Returning' : null);

            $lead = $this->assign->handle($lead, $owner, $actor, $inBulk);
            $this->setNextAction->handle($lead, $next ?? new NextStep(FollowUpType::Call, $dueAt, 'First call'), $actor);

            event(new LeadCreated($lead, $actor));

            return $lead;
        });
    }
}

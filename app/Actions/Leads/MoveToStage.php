<?php

namespace App\Actions\Leads;

use App\Actions\Activities\LogActivity;
use App\Enums\ActivityType;
use App\Events\StageChanged;
use App\Models\Lead;
use App\Models\LeadStatusChange;
use App\Models\MasterDataOption;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Writes a stage change everywhere it is recorded. Screens use ChangeStage or CloseLead, which hold the rules. */
class MoveToStage
{
    public function __construct(private readonly LogActivity $log) {}

    /** @param  array<string, mixed>  $attributes  saved on the lead together with the stage */
    public function handle(Lead $lead, MasterDataOption $to, ?User $actor, ?string $note = null, array $attributes = [], ?string $title = null): void
    {
        DB::transaction(function () use ($lead, $to, $actor, $note, $attributes, $title) {
            $from = $lead->stage;

            $lead->update(['stage_id' => $to->id, 'stage_changed_at' => now()] + $attributes);
            $lead->setRelation('stage', $to);

            LeadStatusChange::create(['lead_id' => $lead->id, 'from_stage_id' => $from->id, 'to_stage_id' => $to->id, 'changed_by' => $actor?->id, 'note' => $note]);

            $this->log->handle($lead, ActivityType::Stage, $title ?? "Stage: {$from->label} → {$to->label}", $actor, $note);

            activity('leads')->performedOn($lead)->causedBy($actor)->event('stage_changed')
                ->withProperties(['old' => ['stage' => $from->label], 'attributes' => ['stage' => $to->label]])->log("Moved {$lead->code}");

            event(new StageChanged($lead, $from, $to, $actor));
        });
    }
}

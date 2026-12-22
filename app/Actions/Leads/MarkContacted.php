<?php

namespace App\Actions\Leads;

use App\Domain\Support\MasterData;
use App\Enums\SystemStage;
use App\Models\Lead;
use App\Models\User;

/** The first call or message stops the first-response clock and moves New to Contacted. */
class MarkContacted
{
    public function __construct(private readonly MoveToStage $move, private readonly MasterData $masterData) {}

    public function handle(Lead $lead, User $actor): void
    {
        if ($lead->first_contacted_at === null) {
            $lead->update(['first_contacted_at' => now()]);
        }

        if ($lead->stage->system_meaning === SystemStage::New) {
            $this->move->handle($lead, $this->masterData->option('stage.contacted'), $actor);
        }
    }
}

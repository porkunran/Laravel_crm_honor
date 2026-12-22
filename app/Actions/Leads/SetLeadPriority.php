<?php

namespace App\Actions\Leads;

use App\Actions\Activities\LogActivity;
use App\Domain\Leads\LeadLock;
use App\Enums\ActivityType;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SetLeadPriority
{
    public function __construct(private readonly LogActivity $log) {}

    public function handle(Lead $lead, bool $high, User $actor): void
    {
        DB::transaction(function () use ($lead, $high, $actor) {
            $lead = LeadLock::open($lead);

            if ($lead->is_high_priority !== $high) {
                $lead->update(['is_high_priority' => $high]);
                $this->log->handle($lead, ActivityType::Details, $high ? 'Marked high priority' : 'High priority removed', $actor);
            }
        });
    }
}

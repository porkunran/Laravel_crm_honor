<?php

namespace App\Actions\Inventory;

use App\Domain\Inventory\UnitTransition;
use App\Enums\UnitStatus;
use App\Events\UnitBlockEnded;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;

/** Runs every minute: frees units whose block has run out and tells the executive. */
class ReleaseExpiredBlocks
{
    public function __construct(private readonly ReleaseUnit $release) {}

    public function handle(): int
    {
        $released = 0;

        foreach (Unit::query()->where('status', UnitStatus::Blocked)->where('blocked_until', '<=', now())->pluck('id') as $id) {
            $released += DB::transaction(function () use ($id) {
                $unit = UnitTransition::lock($id);

                // Booked, released or held longer since the list was read.
                if ($unit->status !== UnitStatus::Blocked || $unit->blocked_until?->isFuture()) {
                    return 0;
                }

                $lead = $unit->blockedLead;
                event(new UnitBlockEnded($this->release->handle($unit, null, 'The time it was held for ran out'), $lead));

                return 1;
            });
        }

        return $released;
    }
}

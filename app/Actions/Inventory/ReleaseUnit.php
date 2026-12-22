<?php

namespace App\Actions\Inventory;

use App\Actions\Activities\LogActivity;
use App\Domain\Inventory\UnitTransition;
use App\Enums\ActivityType;
use App\Enums\UnitStatus;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Gives a blocked unit back so others can take it. */
class ReleaseUnit
{
    public function __construct(private readonly LogActivity $log) {}

    public function handle(Unit $unit, ?User $actor, string $why = 'Released'): Unit
    {
        return DB::transaction(function () use ($unit, $actor, $why) {
            $unit = UnitTransition::lock($unit->id);

            if ($unit->status !== UnitStatus::Blocked) {
                throw ValidationException::withMessages(['unit_id' => "Unit {$unit->number} is not blocked any more. Refresh the page."]);
            }

            $lead = $unit->blockedLead;
            UnitTransition::apply($unit, UnitStatus::Available);

            if ($lead) {
                $this->log->handle($lead, ActivityType::Details, "Unit no longer blocked: {$unit->number}", $actor, $why);
            }

            return $unit;
        });
    }
}

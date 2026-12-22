<?php

namespace App\Actions\Inventory;

use App\Domain\Inventory\ProjectLock;
use App\Domain\Inventory\UnitTransition;
use App\Enums\UnitStatus;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Takes out a unit that was added by mistake. */
class RemoveUnit
{
    public function handle(Unit $unit): void
    {
        DB::transaction(function () use ($unit) {
            ProjectLock::editable($unit->project);
            $unit = UnitTransition::lock($unit->id);

            if ($unit->status !== UnitStatus::Available) {
                throw ValidationException::withMessages(['number' => "Unit {$unit->number} is {$unit->status->value}, so it can't be removed"]);
            }

            $unit->delete();
            UnitTransition::refreshProject($unit->project_id);
        });
    }
}

<?php

namespace App\Actions\Inventory;

use App\Domain\Inventory\ProjectLock;
use App\Domain\Inventory\UnitTransition;
use App\Enums\UnitStatus;
use App\Models\Project;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Adds one unit, or corrects one that is still available. Its status is never set here. */
class SaveUnit
{
    public function __construct(private readonly AddUnits $addUnits) {}

    /** @param  array{number: string, tower?: string|null, floor?: int, unit_configuration_id: int, carpet_sqft: int, saleable_sqft: int, facing_id?: int|null}  $data */
    public function handle(Project $project, ?Unit $unit, array $data, User $actor): Unit
    {
        return DB::transaction(function () use ($project, $unit, $data, $actor) {
            $number = AddUnits::number($data['number']);

            if ($unit === null) {
                if ($this->addUnits->handle($project, [$data], $actor)['added'] === 0) {
                    throw ValidationException::withMessages(['number' => "This project already has a unit {$number}"]);
                }

                return $project->units()->where('number', $number)->firstOrFail();
            }

            ProjectLock::editable($project);
            $unit = UnitTransition::lock($unit->id);

            if ($unit->status !== UnitStatus::Available) {
                throw ValidationException::withMessages(['number' => "Unit {$unit->number} is {$unit->status->value}, so its details can't be changed"]);
            }

            if ($project->units()->withTrashed()->where('number', $number)->whereKeyNot($unit->id)->exists()) {
                throw ValidationException::withMessages(['number' => "This project already has a unit {$number}"]);
            }

            $unit->update(['number' => $number] + array_intersect_key($data, array_flip(['floor', 'unit_configuration_id', 'carpet_sqft', 'saleable_sqft', 'facing_id'])));

            return $unit;
        });
    }
}

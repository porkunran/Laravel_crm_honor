<?php

namespace App\Domain\Inventory;

use App\Enums\UnitStatus;
use App\Models\Project;
use App\Models\Unit;
use Illuminate\Validation\ValidationException;

/** The one place a unit's status changes. Lock the unit first, inside the caller's transaction. */
final class UnitTransition
{
    /** Re-reads the unit and holds it, so two people can't act on it at the same moment. */
    public static function lock(int $unitId): Unit
    {
        return Unit::query()->lockForUpdate()->findOrFail($unitId);
    }

    /** @param  array{blocked_for_lead_id?: int|null, blocked_by?: int|null, blocked_until?: mixed}  $block */
    public static function apply(Unit $unit, UnitStatus $to, array $block = []): Unit
    {
        if (! $unit->status->canBecome($to)) {
            throw ValidationException::withMessages(['unit_id' => self::refusal($unit, $to)]);
        }

        $unit->update(['status' => $to] + $block + ['blocked_for_lead_id' => null, 'blocked_by' => null, 'blocked_until' => null]);
        self::refreshProject($unit->project_id);

        return $unit;
    }

    /** "Sold out" follows the units: set when every one is booked or sold, and lifted when one comes back. */
    public static function refreshProject(int $projectId): void
    {
        $project = Project::withTrashed()->findOrFail($projectId);
        $hasUnits = $project->units()->exists();
        $hasFree = $project->units()->whereIn('status', [UnitStatus::Available, UnitStatus::Blocked])->exists();

        $status = $project->status->afterUnitsChange($hasUnits, $hasFree);

        if ($status !== $project->status) {
            $project->update(['status' => $status]);
        }
    }

    private static function refusal(Unit $unit, UnitStatus $to): string
    {
        return match (true) {
            $unit->status === UnitStatus::Booked && $to !== UnitStatus::Available => "Unit {$unit->number} has just been booked. Choose another unit.",
            $unit->status === UnitStatus::Sold => "Unit {$unit->number} is already sold. Choose another unit.",
            $unit->status === UnitStatus::Blocked => "Unit {$unit->number} is already blocked",
            default => "Unit {$unit->number} is {$unit->status->value}, so this can't be done. Refresh the page.",
        };
    }
}

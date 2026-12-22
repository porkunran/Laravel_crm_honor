<?php

namespace App\Actions\Inventory;

use App\Domain\Inventory\ProjectLock;
use App\Domain\Inventory\UnitTransition;
use App\Enums\UnitStatus;
use App\Models\Booking;
use App\Models\Project;
use App\Models\Tower;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Puts units into a project; generating, uploading and adding one by one all end here. Numbers the
 * project already has are left alone. A unit that was sold before units were entered is linked to its booking.
 */
class AddUnits
{
    /**
     * @param  list<array{number: string, tower?: string|null, floor?: int, unit_configuration_id: int, carpet_sqft: int, saleable_sqft: int, facing_id?: int|null}>  $rows
     * @return array{added: int, skipped: int}
     */
    public function handle(Project $project, array $rows, User $actor): array
    {
        return DB::transaction(function () use ($project, $rows, $actor) {
            $project = ProjectLock::editable($project);
            $known = $project->units()->withTrashed()->get()->keyBy('number');
            $towers = $this->towers($project, $rows);
            $new = [];
            $added = [];

            foreach ($rows as $row) {
                $number = self::number($row['number']);
                $existing = $known->get($number);

                if (isset($added[$number]) || ($existing && ! $existing->trashed())) {
                    continue;
                }

                $values = [
                    'tower_id' => $towers[self::number($row['tower'] ?? '')] ?? null, 'unit_configuration_id' => $row['unit_configuration_id'], 'floor' => $row['floor'] ?? 0,
                    'carpet_sqft' => $row['carpet_sqft'], 'saleable_sqft' => $row['saleable_sqft'], 'facing_id' => $row['facing_id'] ?? null, 'status' => UnitStatus::Available->value,
                ];

                if ($existing) {
                    $existing->restore();
                    $existing->update($values);
                } else {
                    $new[] = $values + ['project_id' => $project->id, 'number' => $number, 'created_at' => now(), 'updated_at' => now()];
                }

                $added[$number] = true;
            }

            foreach (array_chunk($new, 500) as $chunk) {
                Unit::insert($chunk);
            }

            if ($added) {
                activity('units')->performedOn($project)->causedBy($actor)->event('units_added')->log('Added '.count($added).' '.Str::plural('unit', count($added))." to {$project->name}");
                $this->linkBookings($project);
            }

            UnitTransition::refreshProject($project->id);

            return ['added' => count($added), 'skipped' => count($rows) - count($added)];
        });
    }

    /** "b 504" and "B504" are the same unit. */
    public static function number(string $typed): string
    {
        return Str::upper((string) preg_replace('/\s+/', '', $typed));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int>
     */
    private function towers(Project $project, array $rows): array
    {
        $ids = [];

        foreach (collect($rows)->groupBy(fn (array $row) => self::number($row['tower'] ?? '')) as $name => $units) {
            if ($name === '') {
                continue;
            }

            $tower = Tower::withTrashed()->firstOrNew(['project_id' => $project->id, 'name' => $name]);
            $tower->floors = max($tower->floors ?? 0, (int) $units->max('floor'));
            $tower->deleted_at = null;
            $tower->save();
            $ids[$name] = $tower->id;
        }

        return $ids;
    }

    private function linkBookings(Project $project): void
    {
        $waiting = Booking::query()->active()->where('project_id', $project->id)->whereNull('unit_id')->orderBy('id')->get();

        foreach ($waiting as $booking) {
            $unit = $project->units()->where('number', self::number($booking->unit_label))->where('status', UnitStatus::Available)->lockForUpdate()->first();

            if ($unit) {
                UnitTransition::apply($unit, UnitStatus::Booked);
                $booking->update(['unit_id' => $unit->id, 'unit_label' => $unit->number]);

                if ($booking->registered_on) {
                    UnitTransition::apply($unit, UnitStatus::Sold);
                }
            }
        }
    }
}

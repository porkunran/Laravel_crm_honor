<?php

namespace App\Actions\Inventory;

use App\Models\Project;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** Makes the units of identical towers: "A, B · 6 floors · 6 flats per floor" gives A101 to B606. */
class GenerateUnits
{
    public const MOST = 2_000;

    public function __construct(private readonly AddUnits $addUnits) {}

    /**
     * @param  list<string>  $towers  empty for a single building without a name
     * @param  array<int, int>  $types  flat position on the floor (1, 2, …) => unit type
     * @return array{added: int, skipped: int}
     */
    public function handle(Project $project, array $towers, int $floors, array $types, User $actor): array
    {
        $configurations = $project->configurations()->whereKey(array_values($types))->get()->keyBy('id');

        if ($configurations->count() !== count(array_unique($types)) || $types === []) {
            throw ValidationException::withMessages(['positions' => 'Choose a unit type for every flat on the floor']);
        }

        if (max(1, count($towers)) * $floors * count($types) > self::MOST) {
            throw ValidationException::withMessages(['floors' => 'That is more than 2,000 units. Add the towers in smaller groups.']);
        }

        $rows = [];

        foreach ($towers ?: [''] as $tower) {
            foreach (range(1, $floors) as $floor) {
                foreach ($types as $position => $type) {
                    $configuration = $configurations[$type];
                    $rows[] = [
                        'number' => self::number($tower, $floor, $position), 'tower' => $tower, 'floor' => $floor, 'unit_configuration_id' => $configuration->id,
                        'carpet_sqft' => $configuration->carpet_min_sqft, 'saleable_sqft' => $configuration->saleable_min_sqft, 'facing_id' => $configuration->facing_id,
                    ];
                }
            }
        }

        return $this->addUnits->handle($project, $rows, $actor);
    }

    public static function number(string $tower, int $floor, int $position): string
    {
        return AddUnits::number($tower.$floor.str_pad((string) $position, 2, '0', STR_PAD_LEFT));
    }
}

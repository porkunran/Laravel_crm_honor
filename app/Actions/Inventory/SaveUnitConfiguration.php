<?php

namespace App\Actions\Inventory;

use App\Domain\Inventory\ProjectLock;
use App\Events\UnitConfigurationChanged;
use App\Models\PriceList;
use App\Models\Project;
use App\Models\UnitConfiguration;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Adds or changes a unit type. The price range is worked out here and each rate is kept in the price history. */
class SaveUnitConfiguration
{
    /** @param  array{bhk: int, property_type_id: int, facing_id?: int|null, carpet_min_sqft: int, carpet_max_sqft?: int|null, saleable_min_sqft: int, saleable_max_sqft?: int|null, rate_per_saleable_sqft: float, planned_units?: int|null}  $data */
    public function handle(Project $project, ?UnitConfiguration $configuration, array $data, User $actor): UnitConfiguration
    {
        return DB::transaction(function () use ($project, $configuration, $data, $actor) {
            $project = ProjectLock::editable($project);
            $configuration ??= new UnitConfiguration(['project_id' => $project->id]);
            $previous = $configuration->exists ? $configuration->rate_per_saleable_sqft : null;

            $data['carpet_max_sqft'] = ($data['carpet_max_sqft'] ?? null) ?: $data['carpet_min_sqft'];
            $data['saleable_max_sqft'] = ($data['saleable_max_sqft'] ?? null) ?: $data['saleable_min_sqft'];

            $configuration->fill($data + self::prices($data['saleable_min_sqft'], $data['saleable_max_sqft'], $data['rate_per_saleable_sqft']))->save();

            if ($previous === null || (float) $previous !== (float) $configuration->rate_per_saleable_sqft) {
                self::keepPrice($configuration, $previous, $actor);
            }

            if ($configuration->wasRecentlyCreated || $configuration->wasChanged()) {
                event(new UnitConfigurationChanged($configuration));
            }

            return $configuration;
        });
    }

    /** @return array{price_min: int, price_max: int} */
    public static function prices(int $from, int $to, float $rate): array
    {
        return ['price_min' => (int) round($from * $rate), 'price_max' => (int) round($to * $rate)];
    }

    public static function keepPrice(UnitConfiguration $configuration, ?string $previous, User $actor): void
    {
        PriceList::create(['project_id' => $configuration->project_id, 'unit_configuration_id' => $configuration->id, 'rate_per_saleable_sqft' => $configuration->rate_per_saleable_sqft, 'previous_rate' => $previous, 'changed_by' => $actor->id]);
    }
}

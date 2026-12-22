<?php

namespace App\Actions\Inventory;

use App\Domain\Inventory\ProjectLock;
use App\Events\UnitConfigurationChanged;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Changes the rate of several unit types in one step: by a percentage, by rupees, or to a new rate. Bookings keep their price. */
class ChangePrices
{
    public const LOWEST = 500;

    public const HIGHEST = 50_000;

    /**
     * @param  list<int>  $configurationIds
     * @param  'percent'|'amount'|'set'  $how
     * @return int how many unit types got a new rate
     */
    public function handle(Project $project, array $configurationIds, string $how, float $value, User $actor): int
    {
        return DB::transaction(function () use ($project, $configurationIds, $how, $value, $actor) {
            $project = ProjectLock::editable($project);
            $changed = 0;

            foreach ($project->configurations()->with('propertyType')->whereKey($configurationIds)->lockForUpdate()->get() as $configuration) {
                $previous = $configuration->rate_per_saleable_sqft;
                $rate = self::newRate((float) $previous, $how, $value);

                if ($rate < self::LOWEST || $rate > self::HIGHEST) {
                    throw ValidationException::withMessages(['value' => "That would make {$configuration->name()} ₹".number_format($rate).' per sq ft. A rate must be from ₹500 to ₹50,000.']);
                }

                if ($rate === (float) $previous) {
                    continue;
                }

                $configuration->update(['rate_per_saleable_sqft' => $rate] + SaveUnitConfiguration::prices($configuration->saleable_min_sqft, $configuration->saleable_max_sqft, $rate));
                SaveUnitConfiguration::keepPrice($configuration, $previous, $actor);
                event(new UnitConfigurationChanged($configuration));
                $changed++;
            }

            if ($changed === 0) {
                throw ValidationException::withMessages(['value' => 'This changes nothing. Choose a unit type and a different rate.']);
            }

            return $changed;
        });
    }

    public static function newRate(float $rate, string $how, float $value): float
    {
        return round(match ($how) {
            'percent' => $rate * (1 + $value / 100),
            'amount' => $rate + $value,
            default => $value,
        }, 2);
    }
}

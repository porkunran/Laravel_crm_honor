<?php

namespace Database\Factories;

use App\Models\MasterDataOption;
use App\Models\Project;
use App\Models\UnitConfiguration;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<UnitConfiguration> */
class UnitConfigurationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(), 'bhk' => 2, 'property_type_id' => fn () => MasterDataOption::query()->where('system_key', 'property_type.apartment')->value('id'),
            'saleable_min_sqft' => 1000, 'saleable_max_sqft' => 1100, 'carpet_min_sqft' => 800, 'carpet_max_sqft' => 880,
            'rate_per_saleable_sqft' => 4000, 'price_min' => 4_000_000, 'price_max' => 4_400_000,
        ];
    }
}

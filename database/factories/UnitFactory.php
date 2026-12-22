<?php

namespace Database\Factories;

use App\Models\Unit;
use App\Models\UnitConfiguration;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An available flat of a new project. Other states are reached through the Actions, as in real use.
 *
 * @extends Factory<Unit>
 */
class UnitFactory extends Factory
{
    public function definition(): array
    {
        return [
            'unit_configuration_id' => UnitConfiguration::factory(),
            'project_id' => fn (array $attributes) => UnitConfiguration::findOrFail($attributes['unit_configuration_id'])->project_id,
            'number' => 'A'.fake()->unique()->numberBetween(101, 9999), 'floor' => 1, 'carpet_sqft' => 800, 'saleable_sqft' => 1000,
        ];
    }

    public function of(UnitConfiguration $configuration): static
    {
        return $this->state(['unit_configuration_id' => $configuration->id]);
    }
}

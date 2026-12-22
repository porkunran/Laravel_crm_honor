<?php

namespace Database\Factories;

use App\Enums\LocalityType;
use App\Enums\ProjectStatus;
use App\Models\Locality;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Project> */
class ProjectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Honour '.fake()->unique()->lastName(),
            'locality_id' => fn () => Locality::query()->where('type', LocalityType::Locality)->value('id'),
            'status' => ProjectStatus::Selling,
        ];
    }
}

<?php

namespace Database\Factories;

use App\Models\ChannelPartner;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ChannelPartner> */
class ChannelPartnerFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->name(), 'firm' => fake()->company(), 'phone' => '+9198'.fake()->unique()->numerify('########')];
    }
}

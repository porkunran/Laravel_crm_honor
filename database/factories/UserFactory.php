<?php

namespace Database\Factories;

use App\Enums\RoleName;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;
use PragmaRX\Google2FA\Google2FA;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+919'.fake()->unique()->numerify('#########'),
            'password' => static::$password ??= Hash::make('password'),
            'is_active' => true,
            'takes_new_leads' => true,
            'theme' => 'system',
        ];
    }

    public function role(RoleName $role): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole($role->value));
    }

    public function admin(): static
    {
        return $this->role(RoleName::Admin)->withTwoFactor();
    }

    public function manager(): static
    {
        return $this->role(RoleName::Manager)->withTwoFactor();
    }

    public function executive(?Team $team = null): static
    {
        return $this->role(RoleName::Executive)->state(['team_id' => $team?->id]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    public function withTwoFactor(): static
    {
        return $this->state(fn () => [
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt((new Google2FA)->generateSecretKey()),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode([RecoveryCode::generate(), RecoveryCode::generate()])),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function withoutTwoFactor(): static
    {
        return $this->state([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ]);
    }
}

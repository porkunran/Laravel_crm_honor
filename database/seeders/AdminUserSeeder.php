<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/** Creates the first admin from ADMIN_* in .env, once. */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        if (User::role(RoleName::Admin->value)->exists()) {
            return;
        }

        $data = config('crm.first_admin');

        if (blank($data['email']) || blank($data['password'])) {
            $this->command->warn('No admin created: set ADMIN_NAME, ADMIN_EMAIL and ADMIN_PASSWORD in .env, then run this again.');

            return;
        }

        $data = Validator::make($data, [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', Password::default()],
        ])->validate();

        User::create($data + ['takes_new_leads' => false])->assignRole(RoleName::Admin->value);
    }
}

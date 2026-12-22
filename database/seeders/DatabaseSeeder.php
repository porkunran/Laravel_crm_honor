<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Every seeder can be run again safely: it adds what is missing and leaves admin edits alone. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            MasterDataSeeder::class,
            LocalitySeeder::class,
            LeadSourceSeeder::class,
            AdminUserSeeder::class,
        ]);
    }
}

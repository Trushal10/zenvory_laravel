<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * ZenvorySeeder is a no-op when demo@zenvory.app already exists, so
     * `php artisan db:seed` is safe to run against a database that is already
     * populated — it will not duplicate the demo workspace. ModuleSeeder runs
     * second because it reads the products and settlements that one writes, and
     * is likewise a no-op on a workspace it has already filled.
     */
    public function run(): void
    {
        $this->call(ZenvorySeeder::class);
        $this->call(ModuleSeeder::class);
    }
}

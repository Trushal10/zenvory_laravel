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
     * populated — it will not duplicate the demo workspace.
     */
    public function run(): void
    {
        $this->call(ZenvorySeeder::class);
    }
}

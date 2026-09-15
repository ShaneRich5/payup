<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * Each seeder is independently runnable via `--class`, so a scenario can be
     * seeded on its own instead of rebuilding the whole database: for example
     * `php artisan db:seed --class=BillSeeder` for just the bill fixtures.
     */
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            BillSeeder::class,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Production has no seed data: admins come from `php artisan restaurant:import-admins`,
        // restaurants are added in the admin panel. For local testing run DemoRestaurantSeeder.
    }
}

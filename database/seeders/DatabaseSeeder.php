<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    // No WithoutModelEvents here: Club/Player generate their codes
    // ("LBC-001", "P-2026-001") in a `created` model event.

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
        ]);

        // Demo logins + clubs for local development only.
        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}

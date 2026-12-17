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

        // Demo logins + clubs — local dev, and staging so there's something
        // to click through and demo accounts to sign in as. Never production
        // (see AuthService::devOtpCodeFor for the one check that stays
        // local-only: dev_otp, which must never leak outside a dev's own
        // machine, is a different and much narrower concern than "is there
        // fixture data in this database"). Must run before AbcinRosterSeeder
        // — DemoSeeder only creates its demo club login when no club exists
        // yet, and the real roster brings 270+ of them.
        if (app()->environment(['local', 'staging'])) {
            $this->call(DemoSeeder::class);
            $this->call(TournamentSeeder::class);
            $this->call(DemoTournamentFlyersSeeder::class);
        }

        $this->call(AbcinRosterSeeder::class);
    }
}

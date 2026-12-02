<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Role as RoleEnum;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    /**
     * Create one Spatie role per App\Enums\Role case.
     *
     * Permissions (Clubs/Players/Coordinators/Payments/News/Rankings/...) are
     * deliberately not seeded here yet — each module (M3 onward) adds the
     * permissions it owns and assigns them to the roles in §2 of the
     * Requirements doc as that module lands, rather than guessing them all
     * up front in M0.
     */
    public function run(): void
    {
        foreach (RoleEnum::cases() as $role) {
            Role::firstOrCreate([
                'name' => $role->value,
                'guard_name' => 'web',
            ]);
        }
    }
}

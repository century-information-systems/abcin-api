<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Club;
use App\Models\Membership;
use App\Models\NewsArticle;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Local/dev data only (never run in production — see DatabaseSeeder):
 * one login per admin role plus a few clubs with members.
 * Every demo account's password is "password1".
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $contentManager = null;

        foreach ([
            Role::SuperAdmin, Role::Secretary, Role::ContentManager, Role::FinancialSecretary,
        ] as $role) {
            $user = User::firstOrCreate(
                ['email' => str_replace('_', '', $role->value).'@abcin.test'],
                ['name' => 'Demo '.$role->label(), 'phone' => '+2348000000000', 'password' => 'password1', 'status' => 'active'],
            );
            $user->syncRoles([$role->value]);

            if ($role === Role::ContentManager) {
                $contentManager = $user;
            }
        }

        if (! NewsArticle::exists()) {
            NewsArticle::factory()->count(3)->published()->create(['author_id' => $contentManager->id]);
            NewsArticle::factory()->create(['author_id' => $contentManager->id]); // one draft, unpublished
        }

        if (Club::exists()) {
            return;
        }

        $lagos = Club::factory()->create([
            'name' => 'Lagos Badminton Club',
            'state' => 'Lagos',
            'user_id' => User::factory()->create([
                'name' => 'Lagos Badminton Club', 'email' => 'club@abcin.test', 'password' => 'password1', 'status' => 'active',
            ])->assignRole(Role::Club->value)->id,
        ]);
        Membership::factory()->count(6)->for($lagos)->create();
        Membership::factory()->count(2)->pending()->for($lagos)->create();

        Club::factory()->create(['name' => 'Abuja Shuttlers Club', 'state' => 'Abuja (FCT)']);
        Club::factory()->pending()->create(['name' => 'Kano Smashers', 'state' => 'Kano']);
    }
}

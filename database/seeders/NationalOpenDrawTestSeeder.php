<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\EventEntry;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Local draw fixture for the ABCIN National Open Men's Singles event. */
class NationalOpenDrawTestSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $tournament = Tournament::where('name', 'Abcin national Opent')->firstOrFail();
            $event = $tournament->events()->where('code', 'active_men_singles')->firstOrFail();

            foreach (range(1, 6) as $number) {
                $email = "draw-test-{$number}@example.invalid";
                $user = User::firstOrCreate(['email' => $email], [
                    'name' => "Draw Test Player {$number}",
                    'password' => Hash::make(Str::random(40)),
                    'email_verified_at' => now(),
                ]);
                $user->assignRole(Role::Player->value);

                $player = Player::firstOrCreate(['email' => $email], [
                    'user_id' => $user->id,
                    'name' => "Draw Test Player {$number}",
                    'phone' => sprintf('+234800000%04d', $number),
                    'gender' => 'male',
                    'date_of_birth' => '1998-01-01',
                    'category' => 'active',
                    'status' => 'active',
                    'verified_at' => now(),
                    'verified_by' => $tournament->created_by,
                ]);

                EventEntry::firstOrCreate([
                    'tournament_event_id' => $event->id,
                    'player_id' => $player->id,
                ], [
                    'status' => 'approved',
                    'reviewed_by' => $tournament->created_by,
                    'reviewed_at' => now(),
                ]);
            }
        });
    }
}

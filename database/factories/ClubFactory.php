<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ClubStatus;
use App\Enums\OfficialRole;
use App\Enums\Role;
use App\Models\Club;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Club>
 */
class ClubFactory extends Factory
{
    public function definition(): array
    {
        $chairman = fake()->name();

        return [
            'user_id' => User::factory()->state(['status' => 'active'])
                ->afterCreating(fn (User $user) => $user->assignRole(Role::Club->value)),
            'name' => fake()->city().' Badminton Club',
            'address' => fake()->streetAddress(),
            'state' => fake()->randomElement(['Lagos', 'Abuja Federal Capital Territory', 'Kano', 'Rivers', 'Oyo', 'Kaduna']),
            'chairman_name' => $chairman,
            'registration_date' => now()->toDateString(),
            'status' => ClubStatus::Active,
        ];
    }

    public function pending(): static
    {
        return $this->state(['status' => ClubStatus::Pending]);
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Club $club) {
            $club->officials()->create(['name' => $club->chairman_name, 'role' => OfficialRole::Chairman]);
        });
    }
}

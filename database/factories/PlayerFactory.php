<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PlayerCategory;
use App\Models\Player;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Player>
 */
class PlayerFactory extends Factory
{
    public function definition(): array
    {
        $gender = fake()->randomElement(['male', 'female']);

        return [
            'name' => fake()->name($gender),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+23480'.fake()->numerify('########'),
            'gender' => $gender,
            'date_of_birth' => fake()->dateTimeBetween('-50 years', '-12 years')->format('Y-m-d'),
            'category' => fake()->randomElement(PlayerCategory::cases()),
            'status' => 'active',
        ];
    }
}

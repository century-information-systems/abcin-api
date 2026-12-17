<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Coordinator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Coordinator>
 */
class CoordinatorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'role' => fake()->randomElement(['Zonal Coordinator', 'State Representative']),
            'zone' => fake()->randomElement(['North Central', 'South West', 'South East', 'North West']),
            'state' => fake()->randomElement(['Lagos', 'Abuja Federal Capital Territory', 'Kano', 'Rivers', 'Oyo', 'Kaduna']),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->phoneNumber(),
            'bio' => fake()->sentence(),
        ];
    }
}

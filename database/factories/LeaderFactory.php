<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\LeaderGroup;
use App\Models\Leader;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Leader>
 */
class LeaderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'group' => LeaderGroup::Exco,
            'position' => 'Executive Member',
            'bio' => fake()->sentence(),
            'sort_order' => 0,
            'is_published' => false,
        ];
    }

    public function published(): static
    {
        return $this->state(['is_published' => true]);
    }
}

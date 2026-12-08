<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MatchOutcome;
use App\Enums\PlayerCategory;
use App\Models\MatchResult;
use App\Models\Player;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MatchResult>
 */
class MatchResultFactory extends Factory
{
    public function definition(): array
    {
        return [
            'player_id' => Player::factory(),
            'opponent_id' => null,
            'opponent_name' => fake()->name(),
            'category' => PlayerCategory::Active,
            'result' => MatchOutcome::Win,
            'points' => fake()->numberBetween(10, 100),
            'tournament_name' => fake()->city().' Open',
            'played_on' => now()->toDateString(),
            'recorded_by' => User::factory(),
            'notes' => null,
        ];
    }

    public function loss(): static
    {
        return $this->state(['result' => MatchOutcome::Loss]);
    }

    public function veteran(): static
    {
        return $this->state(['category' => PlayerCategory::Veteran]);
    }
}

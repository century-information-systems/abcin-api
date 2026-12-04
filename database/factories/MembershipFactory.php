<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MembershipStatus;
use App\Enums\MembershipType;
use App\Models\Club;
use App\Models\Membership;
use App\Models\Player;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Membership>
 */
class MembershipFactory extends Factory
{
    public function definition(): array
    {
        return [
            'player_id' => Player::factory(),
            'club_id' => Club::factory(),
            'type' => MembershipType::Primary,
            'status' => MembershipStatus::Approved,
            'approved_at' => now(),
        ];
    }

    public function pending(): static
    {
        return $this->state(['status' => MembershipStatus::Pending, 'approved_at' => null]);
    }
}

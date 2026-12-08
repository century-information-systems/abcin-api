<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PlayerCategory;
use App\Models\MatchResult;
use App\Models\Player;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RankingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_the_leaderboard_orders_players_by_total_points_within_a_category(): void
    {
        $leader = Player::factory()->create(['category' => PlayerCategory::Active, 'name' => 'Ada']);
        $runnerUp = Player::factory()->create(['category' => PlayerCategory::Active, 'name' => 'Bola']);

        MatchResult::factory()->create(['player_id' => $leader->id, 'category' => PlayerCategory::Active, 'points' => 80]);
        MatchResult::factory()->create(['player_id' => $leader->id, 'category' => PlayerCategory::Active, 'points' => 40]);
        MatchResult::factory()->create(['player_id' => $runnerUp->id, 'category' => PlayerCategory::Active, 'points' => 90]);

        $response = $this->getJson('/api/v1/rankings?category=active');

        $response->assertOk()
            ->assertJsonPath('data.0.player.name', 'Ada')
            ->assertJsonPath('data.0.points', 120)
            ->assertJsonPath('data.0.rank', 1)
            ->assertJsonPath('data.1.player.name', 'Bola')
            ->assertJsonPath('data.1.points', 90)
            ->assertJsonPath('data.1.rank', 2);
    }

    public function test_categories_never_mix_on_the_leaderboard(): void
    {
        $active = Player::factory()->create(['category' => PlayerCategory::Active]);
        $veteran = Player::factory()->create(['category' => PlayerCategory::Veteran]);

        MatchResult::factory()->create(['player_id' => $active->id, 'category' => PlayerCategory::Active, 'points' => 10]);
        MatchResult::factory()->create(['player_id' => $veteran->id, 'category' => PlayerCategory::Veteran, 'points' => 999]);

        $response = $this->getJson('/api/v1/rankings?category=active');

        $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.points', 10);
    }

    public function test_delta_reflects_movement_against_the_rank_30_days_ago(): void
    {
        $player = Player::factory()->create(['category' => PlayerCategory::Active]);
        $rival = Player::factory()->create(['category' => PlayerCategory::Active]);

        // 40 days ago: rival led. Then the player closes the gap with a
        // recent win, overtaking the rival — player should show a positive delta.
        MatchResult::factory()->create([
            'player_id' => $rival->id, 'category' => PlayerCategory::Active, 'points' => 50,
            'played_on' => now()->subDays(40),
        ]);
        MatchResult::factory()->create([
            'player_id' => $player->id, 'category' => PlayerCategory::Active, 'points' => 10,
            'played_on' => now()->subDays(40),
        ]);
        MatchResult::factory()->create([
            'player_id' => $player->id, 'category' => PlayerCategory::Active, 'points' => 60,
            'played_on' => now()->subDays(5),
        ]);

        $response = $this->getJson('/api/v1/rankings?category=active');

        $response->assertOk()
            ->assertJsonPath('data.0.player.id', $player->id) // now leading: 10 + 60 = 70 > 50
            ->assertJsonPath('data.0.delta', 1); // was rank 2 thirty days ago, now rank 1
    }

    public function test_recent_moves_are_capped_at_five_and_newest_first(): void
    {
        $player = Player::factory()->create(['category' => PlayerCategory::Active]);

        foreach (range(1, 7) as $daysAgo) {
            MatchResult::factory()->create([
                'player_id' => $player->id,
                'category' => PlayerCategory::Active,
                'opponent_name' => "Opponent {$daysAgo}",
                'played_on' => now()->subDays($daysAgo),
            ]);
        }

        $response = $this->getJson('/api/v1/rankings?category=active');

        $response->assertOk()
            ->assertJsonCount(5, 'data.0.recent_moves')
            ->assertJsonPath('data.0.recent_moves.0.opponent', 'Opponent 1'); // least-days-ago (most recent) first
    }

    public function test_the_leaderboard_is_public_and_needs_no_authentication(): void
    {
        $this->getJson('/api/v1/rankings')->assertOk();
    }
}

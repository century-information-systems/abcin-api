<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Membership;
use App\Models\Player;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** CR-14 — the logged-out public player directory and player profiles. */
class PublicPlayerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class); // ClubFactory mints the club's own login role
    }

    public function test_only_active_verified_players_are_listed(): void
    {
        $this->player(['name' => 'Verified Ada', 'player_code' => 'P-2026-001']);
        $this->player(['name' => 'Unverified Ada', 'player_code' => null]);
        $this->player(['name' => 'Pending Ada', 'status' => 'pending', 'player_code' => 'P-2026-002']);

        $this->getJson('/api/v1/public/players')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Verified Ada');
    }

    public function test_the_public_resource_carries_no_private_fields(): void
    {
        $player = $this->player(['player_code' => 'P-2026-003']);

        $data = $this->getJson("/api/v1/public/players/{$player->player_code}")->assertOk()->json('data');

        foreach (['email', 'phone', 'nin', 'date_of_birth', 'user_id', 'status'] as $privateField) {
            $this->assertArrayNotHasKey($privateField, $data);
        }
        $this->assertSame('P-2026-003', $data['player_code']);
    }

    public function test_the_list_links_a_player_to_their_approved_club_only(): void
    {
        $player = $this->player(['player_code' => 'P-2026-004']);
        $approved = Club::factory()->create(['name' => 'Lagos Badminton Club']);
        $pending = Club::factory()->create(['name' => 'Pending BC']);

        Membership::factory()->create(['player_id' => $player->id, 'club_id' => $approved->id]);
        Membership::factory()->pending()->create(['player_id' => $player->id, 'club_id' => $pending->id]);

        $data = $this->getJson('/api/v1/public/players')->assertOk()->json('data.0');

        $this->assertSame('Lagos Badminton Club', $data['club']['name']);
        $this->assertSame($approved->id, $data['club']['id']);
    }

    public function test_the_profile_shows_approved_memberships_and_the_match_record(): void
    {
        $player = $this->player(['player_code' => 'P-2026-005']);
        Membership::factory()->create(['player_id' => $player->id]);
        Membership::factory()->pending()->create(['player_id' => $player->id]);

        $player->matchResults()->create([
            'opponent_name' => 'A. Opponent', 'category' => $player->category,
            'result' => 'win', 'points' => 40, 'played_on' => now()->toDateString(),
            'recorded_by' => User::factory()->create()->id,
        ]);
        $player->matchResults()->create([
            'opponent_name' => 'B. Opponent', 'category' => $player->category,
            'result' => 'loss', 'points' => 25, 'played_on' => now()->toDateString(),
            'recorded_by' => $player->matchResults()->first()->recorded_by,
        ]);

        $data = $this->getJson("/api/v1/public/players/{$player->player_code}")->assertOk()->json('data');

        $this->assertCount(1, $data['memberships']); // the pending one stays private
        $this->assertSame(1, $data['record']['wins']);
        $this->assertSame(1, $data['record']['losses']);
        $this->assertSame(2, $data['record']['matches']);
        $this->assertSame(65, $data['record']['points']);
        $this->assertCount(2, $data['recent_results']);
    }

    public function test_the_list_filters_by_search_club_and_zone(): void
    {
        $lagos = Club::factory()->create(['club_code' => 'LAG-001', 'state' => 'Lagos']);
        $kano = Club::factory()->create(['club_code' => 'KAN-001', 'state' => 'Kano']);

        $ada = $this->player(['name' => 'Ada Obi', 'player_code' => 'P-2026-006']);
        $bala = $this->player(['name' => 'Bala Musa', 'player_code' => 'P-2026-007']);
        Membership::factory()->create(['player_id' => $ada->id, 'club_id' => $lagos->id]);
        Membership::factory()->create(['player_id' => $bala->id, 'club_id' => $kano->id]);

        $this->getJson('/api/v1/public/players?search=Ada')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Ada Obi');

        $this->getJson('/api/v1/public/players?club=KAN-001')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Bala Musa');

        $this->getJson('/api/v1/public/players?zone=South West')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Ada Obi');
    }

    public function test_an_inactive_or_unverified_player_is_not_reachable_by_code(): void
    {
        $this->player(['player_code' => 'P-2026-008', 'status' => 'suspended']);
        $this->player(['player_code' => null]);

        $this->getJson('/api/v1/public/players/P-2026-008')->assertNotFound();
        $this->getJson('/api/v1/public/players/P-2026-999')->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function player(array $attributes = []): Player
    {
        return Player::factory()->create(array_merge([
            'status' => 'active',
            'player_code' => 'P-2026-000',
            'verified_at' => now(),
        ], $attributes));
    }
}

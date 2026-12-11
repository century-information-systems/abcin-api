<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PlayerCategory;
use App\Enums\Role;
use App\Models\MatchResult;
use App\Models\Player;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MatchResultTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_technical_can_record_a_result_against_a_registered_opponent_and_both_rows_are_created(): void
    {
        $player = Player::factory()->create(['category' => PlayerCategory::Active]);
        $opponent = Player::factory()->create(['category' => PlayerCategory::Active]);
        Sanctum::actingAs($this->userWithRole(Role::Technical));

        $response = $this->postJson('/api/v1/match-results', [
            'player_id' => $player->id,
            'opponent_id' => $opponent->id,
            'result' => 'win',
            'points' => 50,
            'opponent_points' => 5,
            'played_on' => now()->toDateString(),
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.player.id', $player->id)
            ->assertJsonPath('data.result', 'win')
            ->assertJsonPath('data.points', 50);

        $this->assertDatabaseHas('match_results', ['player_id' => $player->id, 'opponent_id' => $opponent->id, 'result' => 'win', 'points' => 50]);
        $this->assertDatabaseHas('match_results', ['player_id' => $opponent->id, 'opponent_id' => $player->id, 'result' => 'loss', 'points' => 5]);
        $this->assertDatabaseCount('match_results', 2);
    }

    public function test_content_manager_can_apply_tournament_ranking_points_manually(): void
    {
        $player = Player::factory()->create(['category' => PlayerCategory::Active]);
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));

        $this->postJson('/api/v1/match-results', [
            'player_id' => $player->id,
            'opponent_name' => 'Tournament opponent',
            'result' => 'win',
            'points' => 50,
            'tournament_name' => 'Lagos Open',
            'played_on' => now()->toDateString(),
        ])->assertCreated();

        $this->assertDatabaseCount('match_results', 1);
    }

    public function test_recording_against_a_free_text_opponent_creates_only_one_row(): void
    {
        $player = Player::factory()->create(['category' => PlayerCategory::Active]);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $response = $this->postJson('/api/v1/match-results', [
            'player_id' => $player->id,
            'opponent_name' => 'Viktor Axelsen',
            'result' => 'loss',
            'points' => 0,
            'played_on' => now()->toDateString(),
        ]);

        $response->assertCreated()->assertJsonPath('data.opponent_name', 'Viktor Axelsen');
        $this->assertDatabaseCount('match_results', 1);
    }

    public function test_a_player_with_no_category_cannot_have_a_match_recorded(): void
    {
        $player = Player::factory()->create(['category' => null]);
        Sanctum::actingAs($this->userWithRole(Role::Technical));

        $response = $this->postJson('/api/v1/match-results', [
            'player_id' => $player->id,
            'opponent_name' => 'Someone',
            'result' => 'win',
            'points' => 10,
            'played_on' => now()->toDateString(),
        ]);

        $response->assertStatus(422)->assertJsonPath('message', 'This player has no category on file yet — set one before recording a match.');
    }

    public function test_a_plain_player_cannot_record_or_list_match_results(): void
    {
        $player = Player::factory()->create();
        Sanctum::actingAs($this->userWithRole(Role::Player));

        $this->getJson('/api/v1/match-results')->assertForbidden();
        $this->postJson('/api/v1/match-results', [
            'player_id' => $player->id, 'opponent_name' => 'X', 'result' => 'win', 'points' => 1, 'played_on' => now()->toDateString(),
        ])->assertForbidden();
    }

    public function test_technical_can_update_and_delete_a_match_result(): void
    {
        $match = MatchResult::factory()->create();
        Sanctum::actingAs($this->userWithRole(Role::Technical));

        $this->patchJson("/api/v1/match-results/{$match->id}", ['points' => 999])
            ->assertOk()->assertJsonPath('data.points', 999);

        $this->deleteJson("/api/v1/match-results/{$match->id}")->assertOk();
        $this->assertDatabaseMissing('match_results', ['id' => $match->id]);
    }

    public function test_either_opponent_id_or_opponent_name_is_required(): void
    {
        $player = Player::factory()->create();
        Sanctum::actingAs($this->userWithRole(Role::Technical));

        $this->postJson('/api/v1/match-results', [
            'player_id' => $player->id, 'result' => 'win', 'points' => 10, 'played_on' => now()->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors(['opponent_name']);
    }

    private function userWithRole(Role $role): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole($role->value);
    }
}

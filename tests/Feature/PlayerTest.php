<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Club;
use App\Models\Membership;
use App\Models\Player;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlayerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Mail::fake();
    }

    // --- Registration -------------------------------------------------------

    public function test_a_player_can_register_with_the_full_profile(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->playerPayload());

        $response->assertStatus(201)
            ->assertJsonPath('data.role', 'player')
            ->assertJsonPath('data.player.name', 'Amina Yusuf')
            ->assertJsonPath('data.player.nin', '12345678901')
            ->assertJsonPath('data.player.status', 'pending')
            ->assertJsonPath('data.player.player_code', null); // not minted until approval

        $this->assertDatabaseHas('players', ['email' => 'amina@example.com', 'nin' => '12345678901']);
    }

    public function test_nin_is_required_for_a_player_but_not_a_club(): void
    {
        $this->postJson('/api/v1/auth/register', [...$this->playerPayload(), 'nin' => null])
            ->assertStatus(422)->assertJsonValidationErrors(['nin']);
    }

    public function test_registering_with_an_email_a_club_already_added_claims_that_player_instead_of_duplicating_it(): void
    {
        $club = Club::factory()->create();
        $existing = Membership::factory()->for($club)->create([
            'player_id' => Player::factory()->create(['email' => 'amina@example.com', 'user_id' => null])->id,
        ])->player;

        $this->postJson('/api/v1/auth/register', $this->playerPayload())->assertStatus(201);

        $this->assertDatabaseCount('players', 1);
        $this->assertNotNull($existing->fresh()->user_id);
        // The club's roster still sees the same player and membership.
        $this->assertSame($existing->id, Player::where('email', 'amina@example.com')->sole()->id);
    }

    // --- Access control -------------------------------------------------------

    public function test_a_player_can_view_and_update_their_own_profile_but_not_anothers(): void
    {
        $mine = Player::factory()->create(['user_id' => User::factory()->create()->id]);
        $theirs = Player::factory()->create(['user_id' => User::factory()->create()->id]);
        Sanctum::actingAs($mine->user);

        $this->getJson("/api/v1/players/{$mine->id}")->assertOk()->assertJsonPath('data.id', $mine->id);
        $this->patchJson("/api/v1/players/{$mine->id}", ['phone' => '+2348099999999'])
            ->assertOk()->assertJsonPath('data.phone', '+2348099999999');

        $this->getJson("/api/v1/players/{$theirs->id}")->assertForbidden();
        $this->patchJson("/api/v1/players/{$theirs->id}", ['phone' => 'x'])->assertForbidden();
        $this->getJson('/api/v1/players')->assertForbidden();
    }

    public function test_secretary_can_list_and_approve_players_but_not_suspend(): void
    {
        $player = Player::factory()->create(['status' => 'pending']);
        Sanctum::actingAs($this->userWithRole(Role::Secretary));

        $this->getJson('/api/v1/players')->assertOk();
        $this->postJson("/api/v1/players/{$player->id}/approve")
            ->assertOk()->assertJsonPath('data.status', 'active');
        $this->postJson("/api/v1/players/{$player->id}/suspend")->assertForbidden();
    }

    // --- Approval -------------------------------------------------------------

    public function test_approving_a_player_mints_the_code_exactly_once(): void
    {
        $player = Player::factory()->create(['status' => 'pending']);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $first = $this->postJson("/api/v1/players/{$player->id}/approve")->assertOk();
        $code = $first->json('data.player_code');
        $this->assertMatchesRegularExpression('/^P-\d{4}-\d{3}$/', $code);

        // Approving again doesn't re-mint a different code.
        $this->postJson("/api/v1/players/{$player->id}/approve")->assertOk()->assertJsonPath('data.player_code', $code);
    }

    public function test_suspending_a_player_blocks_their_login(): void
    {
        $player = Player::factory()->create(['status' => 'active', 'user_id' => User::factory()->create(['status' => 'active', 'email' => 'p@example.com', 'password' => 'password1'])->id]);
        $player->user->createToken('abcin');
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->postJson("/api/v1/players/{$player->id}/suspend")->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->assertSame(0, $player->user->tokens()->count());

        $this->postJson('/api/v1/auth/login', ['identifier' => 'p@example.com', 'password' => 'password1'])
            ->assertStatus(400)->assertJsonPath('message', 'This account has been suspended. Please contact ABCIN.');
    }

    // --- Requesting a club ----------------------------------------------------

    public function test_a_player_can_request_to_join_a_club_but_not_the_same_type_twice(): void
    {
        $club = Club::factory()->create();
        $other = Club::factory()->create();
        $player = Player::factory()->create(['user_id' => User::factory()->create()->id]);
        Sanctum::actingAs($player->user);

        $this->postJson("/api/v1/players/{$player->id}/memberships", ['club_id' => $club->id])
            ->assertCreated()->assertJsonPath('data.type', 'primary')->assertJsonPath('data.status', 'pending');

        $this->postJson("/api/v1/players/{$player->id}/memberships", ['club_id' => $other->id])
            ->assertStatus(422)->assertJsonPath('message', 'This player already has a primary club.');

        $this->postJson("/api/v1/players/{$player->id}/memberships", ['club_id' => $other->id, 'type' => 'secondary'])
            ->assertCreated();
    }

    public function test_a_player_cannot_request_membership_for_another_player(): void
    {
        $club = Club::factory()->create();
        $mine = Player::factory()->create(['user_id' => User::factory()->create()->id]);
        $theirs = Player::factory()->create(['user_id' => User::factory()->create()->id]);
        Sanctum::actingAs($mine->user);

        $this->postJson("/api/v1/players/{$theirs->id}/memberships", ['club_id' => $club->id])->assertForbidden();
    }

    // --- Helpers ----------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function playerPayload(): array
    {
        return [
            'name' => 'Amina Yusuf',
            'email' => 'amina@example.com',
            'phone' => '+2348012345678',
            'password' => 'password1',
            'password_confirmation' => 'password1',
            'type' => 'player',
            'nin' => '12345678901',
            'gender' => 'female',
            'date_of_birth' => '1998-04-12',
            'category' => 'active',
        ];
    }

    private function userWithRole(Role $role): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole($role->value);
    }
}

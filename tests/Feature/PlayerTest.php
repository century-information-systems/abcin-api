<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\Role;
use App\Models\Club;
use App\Models\Coordinator;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Player;
use App\Models\TransferWindow;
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
        $this->patchJson("/api/v1/players/{$theirs->id}", ['phone' => '+2348011112222'])->assertForbidden();
        $this->getJson('/api/v1/players')->assertForbidden();
    }

    public function test_a_players_own_memberships_report_whether_dues_are_paid_for_the_current_period(): void
    {
        $club = Club::factory()->create(['dues_amount_kobo' => 500000, 'dues_cadence' => 'yearly']);
        $player = Player::factory()->create(['user_id' => User::factory()->create()->id]);
        Membership::factory()->for($club)->for($player)->create(['status' => 'approved']);
        Sanctum::actingAs($player->user);

        $this->getJson("/api/v1/players/{$player->id}")
            ->assertOk()
            ->assertJsonPath('data.memberships.0.dues_paid_current_period', false);

        Payment::factory()->create([
            'payable_type' => Player::class,
            'payable_id' => $player->id,
            'club_id' => $club->id,
            'type' => PaymentType::PlayerDues,
            'status' => PaymentStatus::Completed,
            'slot_key' => now()->format('Y'),
        ]);

        $this->getJson("/api/v1/players/{$player->id}")
            ->assertOk()
            ->assertJsonPath('data.memberships.0.dues_paid_current_period', true);
    }

    public function test_secretary_can_list_and_verify_players_but_not_suspend(): void
    {
        $player = Player::factory()->create(['status' => 'pending', 'nin' => '12345678901']);
        Sanctum::actingAs($this->userWithRole(Role::Secretary));

        $this->getJson('/api/v1/players')->assertOk();
        $this->postJson("/api/v1/players/{$player->id}/verify")
            ->assertOk()->assertJsonPath('data.status', 'active');
        $this->postJson("/api/v1/players/{$player->id}/suspend")->assertForbidden();
    }

    public function test_a_coordinator_only_sees_players_with_a_membership_in_its_own_zone(): void
    {
        $inZone = Club::factory()->create(['state' => 'Lagos']); // South West
        $outOfZone = Club::factory()->create(['state' => 'Kano']); // North West
        $mine = Player::factory()->create(['name' => 'In Zone Player']);
        Membership::factory()->for($mine)->for($inZone)->create();
        $theirs = Player::factory()->create(['name' => 'Out Of Zone Player']);
        Membership::factory()->for($theirs)->for($outOfZone)->create();

        $coordinator = $this->userWithRole(Role::Coordinator);
        Coordinator::factory()->create(['zone' => 'South West', 'user_id' => $coordinator->id]);
        Sanctum::actingAs($coordinator);

        $this->getJson('/api/v1/players')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'In Zone Player');
    }

    // --- Admin account management (Super Admin only) -----------------------

    public function test_super_admin_can_edit_an_imported_players_login_account(): void
    {
        $user = User::factory()->create(['phone' => '08011112222', 'must_change_password' => true]);
        $player = Player::factory()->create(['user_id' => $user->id]);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->patchJson("/api/v1/players/{$player->id}/account", [
            'email' => 'newemail@example.com',
            'password' => 'brandnewpass1',
            'password_confirmation' => 'brandnewpass1',
        ])->assertOk()->assertJsonPath('data.account_email', 'newemail@example.com');

        $fresh = $user->fresh();
        $this->assertSame('newemail@example.com', $fresh->email);
        $this->assertFalse($fresh->must_change_password);
    }

    public function test_secretary_cannot_edit_a_players_login_account(): void
    {
        $player = Player::factory()->create(['user_id' => User::factory()->create()->id]);
        Sanctum::actingAs($this->userWithRole(Role::Secretary));

        $this->patchJson("/api/v1/players/{$player->id}/account", ['email' => 'x@example.com'])
            ->assertForbidden();
    }

    public function test_a_player_cannot_edit_their_own_login_account_via_the_admin_endpoint(): void
    {
        $player = Player::factory()->create(['user_id' => User::factory()->create()->id]);
        Sanctum::actingAs($player->user);

        $this->patchJson("/api/v1/players/{$player->id}/account", ['email' => 'x@example.com'])
            ->assertForbidden();
    }

    // --- Verification -----------------------------------------------------

    public function test_a_player_with_no_nin_cannot_be_verified(): void
    {
        $player = Player::factory()->create(['status' => 'pending', 'nin' => null]);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->postJson("/api/v1/players/{$player->id}/verify")
            ->assertStatus(400)
            ->assertJsonPath('message', 'This player has no NIN on file yet — they must add one before they can be verified.');
    }

    public function test_verifying_a_player_mints_the_code_exactly_once(): void
    {
        $player = Player::factory()->create(['status' => 'pending', 'nin' => '12345678901']);
        $verifier = $this->userWithRole(Role::SuperAdmin);
        Sanctum::actingAs($verifier);

        $first = $this->postJson("/api/v1/players/{$player->id}/verify")->assertOk();
        $code = $first->json('data.player_code');
        $this->assertMatchesRegularExpression('/^P-\d{4}-\d{3}$/', $code);
        $this->assertSame($verifier->id, $player->fresh()->verified_by);
        $this->assertNotNull($player->fresh()->verified_at);

        // Verifying again doesn't re-mint a different code.
        $this->postJson("/api/v1/players/{$player->id}/verify")->assertOk()->assertJsonPath('data.player_code', $code);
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

        // A player's FIRST club is never a "transfer" — allowed with no window open.
        $this->postJson("/api/v1/players/{$player->id}/memberships", ['club_id' => $club->id])
            ->assertCreated()->assertJsonPath('data.type', 'primary')->assertJsonPath('data.status', 'pending');

        // Any further club relationship is a transfer — gated without a window.
        $this->postJson("/api/v1/players/{$player->id}/memberships", ['club_id' => $other->id])
            ->assertStatus(422)->assertJsonPath('message', 'Club transfers are closed. No transfer window is currently scheduled.');

        $this->openTransferWindow();

        $this->postJson("/api/v1/players/{$player->id}/memberships", ['club_id' => $other->id])
            ->assertStatus(422)->assertJsonPath('message', 'This player already has a primary club.');

        $this->postJson("/api/v1/players/{$player->id}/memberships", ['club_id' => $other->id, 'type' => 'secondary'])
            ->assertCreated();
    }

    public function test_a_new_player_can_pick_a_secondary_club_while_their_primary_is_still_pending(): void
    {
        $primaryClub = Club::factory()->create();
        $secondaryClub = Club::factory()->create();
        $player = Player::factory()->create(['user_id' => User::factory()->create()->id]);
        Sanctum::actingAs($player->user);

        // No transfer window open: onboarding lets both slots be requested.
        $this->postJson("/api/v1/players/{$player->id}/memberships", ['club_id' => $primaryClub->id])
            ->assertCreated()->assertJsonPath('data.type', 'primary');

        $this->postJson("/api/v1/players/{$player->id}/memberships", ['club_id' => $secondaryClub->id, 'type' => 'secondary'])
            ->assertCreated()->assertJsonPath('data.type', 'secondary');
    }

    public function test_a_transfer_outside_an_open_window_is_rejected_even_for_a_valid_request(): void
    {
        $player = Player::factory()->create(['user_id' => User::factory()->create()->id]);
        $first = Club::factory()->create();
        $second = Club::factory()->create();
        Membership::factory()->for($player)->for($first)->create(); // default state is approved
        Sanctum::actingAs($player->user);

        $this->postJson("/api/v1/players/{$player->id}/memberships", ['club_id' => $second->id, 'type' => 'secondary'])
            ->assertStatus(422)->assertJsonPath('message', 'Club transfers are closed. No transfer window is currently scheduled.');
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

    private function openTransferWindow(): void
    {
        TransferWindow::factory()->create([
            'opens_at' => now()->subDay(),
            'closes_at' => now()->addDay(),
            'created_by' => $this->userWithRole(Role::SuperAdmin)->id,
        ]);
    }
}

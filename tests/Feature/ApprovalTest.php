<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MembershipStatus;
use App\Enums\MembershipType;
use App\Enums\Role;
use App\Models\Club;
use App\Models\Membership;
use App\Models\Player;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    // --- Access control -----------------------------------------------------

    public function test_a_club_cannot_approve_or_reject_its_own_membership(): void
    {
        $club = Club::factory()->create();
        $membership = Membership::factory()->pending()->for($club)->create();
        Sanctum::actingAs($club->user);

        $this->getJson('/api/v1/approvals')->assertForbidden();
        $this->postJson("/api/v1/approvals/memberships/{$membership->id}/approve")->assertForbidden();
        $this->postJson("/api/v1/approvals/memberships/{$membership->id}/reject", ['reason' => 'x'])->assertForbidden();

        $this->assertSame(MembershipStatus::Pending, $membership->fresh()->status);
    }

    public function test_secretary_can_approve_and_reject_memberships(): void
    {
        $approve = Membership::factory()->pending()->create();
        $reject = Membership::factory()->pending()->create();
        Sanctum::actingAs($this->userWithRole(Role::Secretary));

        $this->postJson("/api/v1/approvals/memberships/{$approve->id}/approve")
            ->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertNotNull($approve->fresh()->approved_at);

        $this->postJson("/api/v1/approvals/memberships/{$reject->id}/reject", ['reason' => 'No ID document on file'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', 'No ID document on file');

        // Rejected rows are kept, not deleted.
        $this->assertDatabaseHas('memberships', ['id' => $reject->id, 'status' => 'rejected']);
    }

    public function test_rejecting_a_membership_requires_a_reason(): void
    {
        $membership = Membership::factory()->pending()->create();
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->postJson("/api/v1/approvals/memberships/{$membership->id}/reject", [])
            ->assertStatus(422)->assertJsonValidationErrors(['reason']);
    }

    // --- The point of keeping rejected rows ----------------------------------

    public function test_a_player_can_request_the_same_type_again_after_a_rejection(): void
    {
        $firstClub = Club::factory()->create();
        $secondClub = Club::factory()->create();
        $player = Player::factory()->create(['user_id' => User::factory()->create()->id]);
        $request = Membership::factory()->pending()->for($player)->for($firstClub)->create(['type' => MembershipType::Primary]);

        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));
        $this->postJson("/api/v1/approvals/memberships/{$request->id}/reject", ['reason' => 'Could not verify identity'])
            ->assertOk();

        // The rejection does not permanently consume the "primary" slot.
        Sanctum::actingAs($player->user);
        $this->postJson("/api/v1/players/{$player->id}/memberships", ['club_id' => $secondClub->id])
            ->assertCreated()->assertJsonPath('data.type', 'primary');
    }

    // --- The queue ------------------------------------------------------------

    public function test_the_queue_lists_pending_memberships_oldest_first_and_filters_by_club(): void
    {
        $club = Club::factory()->create();
        $other = Club::factory()->create();
        $older = Membership::factory()->pending()->for($club)->create();
        $newer = Membership::factory()->pending()->for($club)->create();
        Membership::factory()->pending()->for($other)->create();
        Membership::factory()->create(); // approved — not in the queue

        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $all = $this->getJson('/api/v1/approvals')->assertOk();
        $all->assertJsonCount(3, 'data');
        $this->assertSame($older->id, $all->json('data.0.id'));
        $this->assertSame($newer->id, $all->json('data.1.id'));

        $this->getJson("/api/v1/approvals?club_id={$club->id}")->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_the_player_queue_is_separate_from_the_membership_queue(): void
    {
        Player::factory()->create(['status' => 'pending']);
        Player::factory()->create(['status' => 'active']);
        Membership::factory()->pending()->create();
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->getJson('/api/v1/approvals?kind=player')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/approvals?kind=membership')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_approving_a_player_through_approvals_mints_the_code_the_same_as_players_endpoint(): void
    {
        $player = Player::factory()->create(['status' => 'pending']);
        Sanctum::actingAs($this->userWithRole(Role::Secretary));

        $this->postJson("/api/v1/approvals/players/{$player->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.player_code', fn ($code) => $code !== null);
    }

    private function userWithRole(Role $role): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole($role->value);
    }
}

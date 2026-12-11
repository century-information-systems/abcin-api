<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MembershipStatus;
use App\Enums\MembershipType;
use App\Enums\Role;
use App\Models\Club;
use App\Models\Coordinator;
use App\Models\Membership;
use App\Models\Payment;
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

    public function test_a_club_can_decide_its_own_membership_but_not_another_clubs(): void
    {
        $club = Club::factory()->create();
        $other = Club::factory()->create();
        $mine = Membership::factory()->pending()->for($club)->create();
        $theirs = Membership::factory()->pending()->for($other)->create();
        $this->payRegistration($club); // CR-8 — deciding a membership needs good standing
        Sanctum::actingAs($club->user);

        // Its own queue, scoped — never sees another club's pending row.
        $this->getJson('/api/v1/approvals')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);

        $this->postJson("/api/v1/approvals/memberships/{$theirs->id}/approve")->assertForbidden();
        $this->postJson("/api/v1/approvals/memberships/{$theirs->id}/reject", ['reason' => 'x'])->assertForbidden();
        $this->assertSame(MembershipStatus::Pending, $theirs->fresh()->status);

        $this->postJson("/api/v1/approvals/memberships/{$mine->id}/approve")
            ->assertOk()->assertJsonPath('data.status', 'approved');
    }

    public function test_deciding_a_membership_twice_is_rejected(): void
    {
        $membership = Membership::factory()->pending()->create();
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->postJson("/api/v1/approvals/memberships/{$membership->id}/approve")->assertOk();
        $this->postJson("/api/v1/approvals/memberships/{$membership->id}/approve")
            ->assertStatus(400)->assertJsonPath('message', 'This request has already been decided.');
    }

    public function test_super_admin_can_approve_and_reject_any_clubs_memberships(): void
    {
        $approve = Membership::factory()->pending()->create();
        $reject = Membership::factory()->pending()->create();
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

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

    /**
     * Deciding moved from Secretary to the owning club + Super Admin only —
     * a deliberate change: the club decides who belongs to it, not ABCIN's
     * general support role. Secretary keeps read access to the queue.
     */
    public function test_secretary_can_view_the_queue_but_can_no_longer_decide_it(): void
    {
        $membership = Membership::factory()->pending()->create();
        Sanctum::actingAs($this->userWithRole(Role::Secretary));

        $this->getJson('/api/v1/approvals')->assertOk();
        $this->postJson("/api/v1/approvals/memberships/{$membership->id}/approve")->assertForbidden();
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

    public function test_a_clubs_own_queue_ignores_a_club_id_filter_and_only_ever_shows_its_own(): void
    {
        $club = Club::factory()->create();
        $other = Club::factory()->create();
        Membership::factory()->pending()->for($club)->create();
        Membership::factory()->pending()->for($other)->create();
        Sanctum::actingAs($club->user);

        // Even asking for the other club's id explicitly stays scoped to its own.
        $this->getJson("/api/v1/approvals?club_id={$other->id}")->assertOk()->assertJsonCount(1, 'data');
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

    public function test_verifying_a_player_through_approvals_mints_the_code_the_same_as_players_endpoint(): void
    {
        $player = Player::factory()->create(['status' => 'pending', 'nin' => '12345678901']);
        Sanctum::actingAs($this->userWithRole(Role::Secretary));

        $this->postJson("/api/v1/approvals/players/{$player->id}/verify")
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.player_code', fn ($code) => $code !== null);
    }

    // --- Coordinator zone scoping ---------------------------------------------

    public function test_a_coordinator_only_sees_pending_memberships_for_clubs_in_its_own_zone(): void
    {
        $inZone = Club::factory()->create(['state' => 'Lagos']); // South West
        $outOfZone = Club::factory()->create(['state' => 'Kano']); // North West
        $mine = Membership::factory()->pending()->for($inZone)->create();
        Membership::factory()->pending()->for($outOfZone)->create();

        Sanctum::actingAs($this->coordinatorFor('South West'));

        $response = $this->getJson('/api/v1/approvals')->assertOk();
        $response->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
    }

    public function test_a_coordinator_cannot_decide_a_membership_outside_its_zone(): void
    {
        $inZone = Club::factory()->create(['state' => 'Lagos']);
        $outOfZone = Club::factory()->create(['state' => 'Kano']);
        $this->payRegistration($inZone);
        $this->payRegistration($outOfZone);
        $mine = Membership::factory()->pending()->for($inZone)->create();
        $theirs = Membership::factory()->pending()->for($outOfZone)->create();

        Sanctum::actingAs($this->coordinatorFor('South West'));

        $this->postJson("/api/v1/approvals/memberships/{$theirs->id}/approve")->assertForbidden();
        $this->postJson("/api/v1/approvals/memberships/{$mine->id}/approve")->assertOk();
    }

    public function test_a_coordinator_only_sees_pending_players_with_a_membership_in_its_own_zone(): void
    {
        $inZone = Club::factory()->create(['state' => 'Rivers']); // South South
        $outOfZone = Club::factory()->create(['state' => 'Enugu']); // South East
        $mine = Player::factory()->create(['status' => 'pending']);
        Membership::factory()->for($mine)->for($inZone)->create(['status' => MembershipStatus::Pending]);
        $theirs = Player::factory()->create(['status' => 'pending']);
        Membership::factory()->for($theirs)->for($outOfZone)->create(['status' => MembershipStatus::Pending]);

        Sanctum::actingAs($this->coordinatorFor('South South'));

        $response = $this->getJson('/api/v1/approvals?kind=player')->assertOk();
        $response->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
    }

    public function test_a_coordinator_cannot_verify_a_player_outside_its_zone(): void
    {
        $inZone = Club::factory()->create(['state' => 'Rivers']);
        $outOfZone = Club::factory()->create(['state' => 'Enugu']);
        $mine = Player::factory()->create(['status' => 'pending', 'nin' => '12345678901']);
        Membership::factory()->for($mine)->for($inZone)->create(['status' => MembershipStatus::Approved]);
        $theirs = Player::factory()->create(['status' => 'pending', 'nin' => '12345678902']);
        Membership::factory()->for($theirs)->for($outOfZone)->create(['status' => MembershipStatus::Approved]);

        Sanctum::actingAs($this->coordinatorFor('South South'));

        $this->postJson("/api/v1/approvals/players/{$theirs->id}/verify")->assertForbidden();
        $this->postJson("/api/v1/approvals/players/{$mine->id}/verify")->assertOk();
    }

    private function coordinatorFor(string $zone): User
    {
        $user = $this->userWithRole(Role::Coordinator);
        Coordinator::factory()->create(['zone' => $zone, 'user_id' => $user->id]);

        return $user;
    }

    private function userWithRole(Role $role): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole($role->value);
    }

    private function payRegistration(Club $club): void
    {
        Payment::factory()->registration()->create([
            'payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id,
        ]);
    }
}

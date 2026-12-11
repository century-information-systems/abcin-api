<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MembershipStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Mail\CoordinatorMessageMail;
use App\Models\Club;
use App\Models\Coordinator;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CoordinatorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_super_admin_can_list_create_update_and_delete_a_coordinator(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $create = $this->postJson('/api/v1/coordinators', [
            'name' => 'Ngozi Eze',
            'role' => 'Zonal Coordinator',
            'zone' => 'South East',
            'state' => 'Enugu',
            'email' => 'ngozi@example.com',
            'phone' => '+2348012345678',
            'bio' => 'Oversees the South East zone.',
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.name', 'Ngozi Eze')
            ->assertJsonPath('data.zone', 'South East');
        $id = $create->json('data.id');

        $this->getJson('/api/v1/coordinators')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/coordinators?zone=North West')->assertOk()->assertJsonCount(0, 'data');

        $this->patchJson("/api/v1/coordinators/{$id}", ['state' => 'Abia'])
            ->assertOk()->assertJsonPath('data.state', 'Abia');

        $this->deleteJson("/api/v1/coordinators/{$id}")->assertOk();
        $this->assertDatabaseCount('coordinators', 0);
    }

    public function test_a_non_super_admin_cannot_manage_coordinators(): void
    {
        $coordinator = Coordinator::factory()->create();
        Sanctum::actingAs($this->userWithRole(Role::Secretary));

        $this->getJson('/api/v1/coordinators')->assertForbidden();
        $this->postJson('/api/v1/coordinators', [
            'name' => 'X', 'role' => 'Zonal Coordinator', 'zone' => 'North Central', 'email' => 'x@example.com',
        ])->assertForbidden();
        $this->patchJson("/api/v1/coordinators/{$coordinator->id}", ['name' => 'X'])->assertForbidden();
        $this->deleteJson("/api/v1/coordinators/{$coordinator->id}")->assertForbidden();
    }

    public function test_super_admin_can_email_a_coordinator(): void
    {
        Mail::fake();
        $coordinator = Coordinator::factory()->create(['email' => 'coordinator@example.com']);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $response = $this->postJson("/api/v1/coordinators/{$coordinator->id}/message", [
            'subject' => 'Upcoming zonal meeting',
            'body' => 'Please confirm your availability for next week.',
        ]);

        $response->assertOk()->assertJsonPath('message', 'Message sent.');
        Mail::assertQueued(CoordinatorMessageMail::class, function ($mail) use ($coordinator) {
            return $mail->coordinator->is($coordinator) && $mail->messageSubject === 'Upcoming zonal meeting';
        });
    }

    public function test_messaging_a_coordinator_requires_a_subject_and_body(): void
    {
        $coordinator = Coordinator::factory()->create();
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->postJson("/api/v1/coordinators/{$coordinator->id}/message", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['subject', 'body']);
    }

    // --- Assigning a real login (post-M11) ------------------------------------

    public function test_super_admin_can_assign_a_login_to_a_coordinator(): void
    {
        $coordinator = Coordinator::factory()->create(['phone' => '08012345678', 'email' => 'zonecoord@example.com']);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $response = $this->postJson("/api/v1/coordinators/{$coordinator->id}/assign-login");

        $response->assertOk()->assertJsonPath('data.coordinator.is_claimed', true);
        $this->assertNull($response->json('data.temporary_password')); // phone-as-password, nothing to relay

        $user = User::where('email', 'zonecoord@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole(Role::Coordinator->value));
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check('08012345678', $user->password));
        $this->assertSame($user->id, $coordinator->fresh()->user_id);
    }

    public function test_a_coordinator_with_no_phone_gets_a_relayable_temporary_password(): void
    {
        $coordinator = Coordinator::factory()->create(['phone' => null, 'email' => 'nophone@example.com']);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $response = $this->postJson("/api/v1/coordinators/{$coordinator->id}/assign-login");

        $response->assertOk();
        $tempPassword = $response->json('data.temporary_password');
        $this->assertNotNull($tempPassword);

        $user = User::where('email', 'nophone@example.com')->firstOrFail();
        $this->assertTrue(Hash::check($tempPassword, $user->password));
    }

    public function test_assigning_a_login_twice_is_rejected(): void
    {
        $coordinator = Coordinator::factory()->create();
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->postJson("/api/v1/coordinators/{$coordinator->id}/assign-login")->assertOk();
        $this->postJson("/api/v1/coordinators/{$coordinator->id}/assign-login")->assertStatus(422);
    }

    public function test_a_non_super_admin_cannot_assign_a_coordinator_login(): void
    {
        $coordinator = Coordinator::factory()->create();
        Sanctum::actingAs($this->userWithRole(Role::Secretary));

        $this->postJson("/api/v1/coordinators/{$coordinator->id}/assign-login")->assertForbidden();
    }

    // --- Zonal report ----------------------------------------------------------

    public function test_a_coordinators_own_report_only_covers_its_own_zone(): void
    {
        $inZone = Club::factory()->create(['state' => 'Lagos']); // South West
        $outOfZone = Club::factory()->create(['state' => 'Kano']); // North West
        Membership::factory()->for($inZone)->create(['status' => MembershipStatus::Approved]);
        Membership::factory()->for($outOfZone)->create(['status' => MembershipStatus::Approved]);
        Payment::factory()->create([
            'club_id' => $inZone->id, 'status' => PaymentStatus::Completed, 'completed_at' => now(), 'amount' => 60000,
        ]);
        Payment::factory()->create([
            'club_id' => $outOfZone->id, 'status' => PaymentStatus::Completed, 'completed_at' => now(), 'amount' => 999999,
        ]);

        $coordinatorUser = $this->userWithRole(Role::Coordinator);
        Coordinator::factory()->create(['zone' => 'South West', 'user_id' => $coordinatorUser->id]);
        Sanctum::actingAs($coordinatorUser);

        $response = $this->getJson('/api/v1/coordinators/me/report')->assertOk();

        // PaymentFactory's own default also creates a throwaway Club with a
        // random state, so assert zone scoping by membership, not an exact
        // count — some of those throwaway clubs legitimately land in-zone.
        $clubIds = collect($response->json('data.clubs'))->pluck('id');
        $this->assertContains($inZone->id, $clubIds);
        $this->assertNotContains($outOfZone->id, $clubIds);
        $thisMonth = now()->format('Y-m');
        $thisMonthEntry = collect($response->json('data.revenue_by_month'))->firstWhere('period', $thisMonth);
        $this->assertSame(60000, $thisMonthEntry['amount']);
    }

    public function test_a_non_coordinator_cannot_view_the_zonal_report(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::Secretary));

        $this->getJson('/api/v1/coordinators/me/report')->assertForbidden();
    }

    private function userWithRole(Role $role): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole($role->value);
    }
}

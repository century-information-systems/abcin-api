<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_only_super_admin_can_list_users(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::Secretary));

        $this->getJson('/api/v1/users')->assertForbidden();

        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->getJson('/api/v1/users')->assertOk();
    }

    public function test_super_admin_can_change_another_users_role(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));
        $target = $this->userWithRole(Role::Secretary);

        $response = $this->patchJson("/api/v1/users/{$target->id}/role", ['role' => Role::Technical->value]);

        $response->assertOk()->assertJsonPath('data.role', 'technical');
        $this->assertTrue($target->fresh()->hasRole(Role::Technical->value));
        $this->assertFalse($target->fresh()->hasRole(Role::Secretary->value));
    }

    public function test_a_super_admin_cannot_change_their_own_role(): void
    {
        $admin = $this->userWithRole(Role::SuperAdmin);
        Sanctum::actingAs($admin);

        $this->patchJson("/api/v1/users/{$admin->id}/role", ['role' => Role::Technical->value])
            ->assertForbidden();
    }

    public function test_suspending_a_user_blocks_their_login_and_revokes_tokens(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));
        $target = $this->userWithRole(Role::Club);
        $target->createToken('test');

        $response = $this->postJson("/api/v1/users/{$target->id}/suspend");

        $response->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->assertSame('suspended', $target->fresh()->status);
        $this->assertSame(0, $target->fresh()->tokens()->count());
    }

    public function test_reactivating_a_suspended_user_restores_their_status(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));
        $target = $this->userWithRole(Role::Club, 'suspended');

        $response = $this->postJson("/api/v1/users/{$target->id}/reactivate");

        $response->assertOk()->assertJsonPath('data.status', 'active');
    }

    public function test_a_super_admin_cannot_suspend_themselves(): void
    {
        $admin = $this->userWithRole(Role::SuperAdmin);
        Sanctum::actingAs($admin);

        $this->postJson("/api/v1/users/{$admin->id}/suspend")->assertForbidden();
    }

    public function test_force_password_reset_flags_the_account(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));
        $target = $this->userWithRole(Role::Player);

        $response = $this->postJson("/api/v1/users/{$target->id}/force-password-reset");

        $response->assertOk()->assertJsonPath('data.must_change_password', true);
        $this->assertTrue($target->fresh()->must_change_password);
    }

    private function userWithRole(Role $role, string $status = 'active'): User
    {
        return User::factory()->create(['status' => $status])->assignRole($role->value);
    }
}

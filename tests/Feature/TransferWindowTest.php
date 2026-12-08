<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\TransferWindow;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TransferWindowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_super_admin_can_open_and_close_a_transfer_window(): void
    {
        $admin = $this->userWithRole(Role::SuperAdmin);
        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/v1/transfer-windows', [
            'name' => '2027 mid-season',
            'opens_at' => now()->addDay()->toIso8601String(),
            'closes_at' => now()->addWeek()->toIso8601String(),
        ]);

        $response->assertCreated()->assertJsonPath('data.name', '2027 mid-season');
        $window = TransferWindow::firstOrFail();

        $this->deleteJson("/api/v1/transfer-windows/{$window->id}")->assertOk();
        $this->assertDatabaseMissing('transfer_windows', ['id' => $window->id]);
    }

    public function test_a_non_admin_cannot_manage_transfer_windows(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::Secretary));

        $this->postJson('/api/v1/transfer-windows', [
            'name' => '2027 mid-season',
            'opens_at' => now()->addDay()->toIso8601String(),
            'closes_at' => now()->addWeek()->toIso8601String(),
        ])->assertForbidden();
    }

    public function test_any_authenticated_user_can_read_the_current_window_status(): void
    {
        TransferWindow::factory()->create([
            'opens_at' => now()->subDay(),
            'closes_at' => now()->addDay(),
            'created_by' => $this->userWithRole(Role::SuperAdmin)->id,
        ]);

        Sanctum::actingAs($this->userWithRole(Role::Player));

        $this->getJson('/api/v1/transfer-windows/current')
            ->assertOk()
            ->assertJsonPath('data.is_open', true)
            ->assertJsonPath('data.current.name', fn ($name) => $name !== null);
    }

    public function test_the_next_window_is_reported_when_none_is_open(): void
    {
        TransferWindow::factory()->create([
            'name' => 'Upcoming window',
            'opens_at' => now()->addWeek(),
            'closes_at' => now()->addWeeks(2),
            'created_by' => $this->userWithRole(Role::SuperAdmin)->id,
        ]);

        Sanctum::actingAs($this->userWithRole(Role::Player));

        $this->getJson('/api/v1/transfer-windows/current')
            ->assertOk()
            ->assertJsonPath('data.is_open', false)
            ->assertJsonPath('data.current', null)
            ->assertJsonPath('data.next.name', 'Upcoming window');
    }

    private function userWithRole(Role $role): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole($role->value);
    }
}

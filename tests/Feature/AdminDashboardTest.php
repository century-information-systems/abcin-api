<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_super_admin_receives_live_dashboard_counts(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::SuperAdmin->value);
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.clubs', 0)
            ->assertJsonPath('data.pending_memberships', 0)
            ->assertJsonPath('data.pending_event_entries', 0);
    }

    public function test_super_admin_payment_trend_uses_completed_payments(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::SuperAdmin->value);
        Sanctum::actingAs($admin);

        $previousMonth = now()->startOfMonth()->subMonth();

        Payment::factory()->create([
            'amount' => 1_500_000,
            'completed_at' => now(),
        ]);
        Payment::factory()->create([
            'amount' => 999_000,
            'completed_at' => $previousMonth->copy()->addDays(5),
        ]);
        Payment::factory()->pending()->create([
            'amount' => 4_000_000,
            'completed_at' => now(),
        ]);

        $response = $this->getJson('/api/v1/admin/dashboard')->assertOk();
        $trend = $response->json('data.payment_trend');

        $this->assertCount(6, $trend);
        $this->assertSame(now()->format('Y-m'), $trend[5]['period']);
        $this->assertSame(1_500_000, $trend[5]['total']);
        $this->assertSame($previousMonth->format('Y-m'), $trend[4]['period']);
        $this->assertSame(999_000, $trend[4]['total']);
        $this->assertSame(0, collect($trend)->sum('total') - 2_499_000);
    }

    public function test_other_roles_cannot_read_the_dashboard(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::Secretary->value);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
    }
}

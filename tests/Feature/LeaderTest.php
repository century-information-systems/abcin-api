<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Leader;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** CR-13 — ABCIN's leadership page (Exco, Past Chairmen, Board of Trustees). */
class LeaderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_the_public_endpoint_only_ever_shows_published_leaders(): void
    {
        Leader::factory()->published()->create(['name' => 'Published Trustee', 'group' => 'bot']);
        Leader::factory()->create(['name' => 'Draft Trustee', 'group' => 'bot']);

        $response = $this->getJson('/api/v1/leaders');

        $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Published Trustee');
    }

    public function test_the_public_endpoint_filters_by_group(): void
    {
        Leader::factory()->published()->create(['group' => 'exco']);
        Leader::factory()->published()->create(['group' => 'past_chairman']);

        $this->getJson('/api/v1/leaders?group=exco')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.group', 'exco');
    }

    public function test_a_content_manager_can_create_publish_and_reorder_leaders(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));

        $create = $this->postJson('/api/v1/admin/leaders', [
            'name' => 'Tunde Bakare', 'group' => 'past_chairman', 'position' => 'Chairman 2015-2018',
        ])->assertCreated()->assertJsonPath('data.is_published', false);
        $id = $create->json('data.id');

        $this->getJson('/api/v1/leaders')->assertOk()->assertJsonCount(0, 'data'); // still a draft

        $this->postJson("/api/v1/admin/leaders/{$id}/publish")->assertOk()->assertJsonPath('data.is_published', true);
        $this->getJson('/api/v1/leaders')->assertOk()->assertJsonCount(1, 'data');

        $second = Leader::factory()->published()->create(['sort_order' => 1]);
        $this->patchJson('/api/v1/admin/leaders/reorder', ['ordered_ids' => [$second->id, $id]])->assertOk();
        $this->assertSame(0, $second->fresh()->sort_order);
        $this->assertSame(1, Leader::find($id)->sort_order);
    }

    public function test_a_non_content_manager_cannot_manage_leaders(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::Club));

        $this->postJson('/api/v1/admin/leaders', ['name' => 'X', 'group' => 'exco'])->assertForbidden();
    }

    public function test_deleting_a_leader_removes_the_row(): void
    {
        $leader = Leader::factory()->create();
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->deleteJson("/api/v1/admin/leaders/{$leader->id}")->assertOk();
        $this->assertDatabaseMissing('leaders', ['id' => $leader->id]);
    }

    private function userWithRole(Role $role): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole($role->value);
    }
}

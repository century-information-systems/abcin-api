<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Mail\CoordinatorMessageMail;
use App\Models\Coordinator;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    private function userWithRole(Role $role): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole($role->value);
    }
}

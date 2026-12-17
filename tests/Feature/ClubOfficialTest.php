<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubOfficial;
use App\Models\Payment;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** CR-12 — club excos, beyond the chairman captured at registration. */
class ClubOfficialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('public');
    }

    public function test_a_club_in_good_standing_can_add_update_and_remove_an_exco(): void
    {
        $club = Club::factory()->create();
        $this->payRegistration($club);
        Sanctum::actingAs($club->user);

        $create = $this->postJson("/api/v1/clubs/{$club->id}/officials", [
            'name' => 'Ngozi Eze', 'role' => 'secretary', 'title' => 'Club Secretary', 'sort_order' => 1,
        ])->assertCreated()->assertJsonPath('data.name', 'Ngozi Eze');
        $id = $create->json('data.id');

        // 2, not 1: ClubFactory already seeds a chairman row on creation.
        $this->getJson("/api/v1/clubs/{$club->id}/officials")->assertOk()->assertJsonCount(2, 'data');

        $this->patchJson("/api/v1/clubs/{$club->id}/officials/{$id}", ['show_publicly' => false])
            ->assertOk()->assertJsonPath('data.show_publicly', false);

        $this->deleteJson("/api/v1/clubs/{$club->id}/officials/{$id}")->assertOk();
        $this->assertDatabaseMissing('club_officials', ['id' => $id]);
    }

    public function test_an_exco_cannot_be_registered_as_a_second_chairman(): void
    {
        $club = Club::factory()->create();
        $this->payRegistration($club);
        Sanctum::actingAs($club->user);

        $this->postJson("/api/v1/clubs/{$club->id}/officials", ['name' => 'X', 'role' => 'chairman'])
            ->assertStatus(422)->assertJsonValidationErrors(['role']);
    }

    public function test_an_overdue_club_cannot_manage_its_excos(): void
    {
        // Past its one-month grace period without paying the registration fee.
        $club = Club::factory()->create([
            'registration_date' => now()->subMonths(2)->toDateString(),
        ]);
        Sanctum::actingAs($club->user);

        $this->postJson("/api/v1/clubs/{$club->id}/officials", ['name' => 'X', 'role' => 'secretary'])
            ->assertForbidden();
    }

    public function test_an_exco_photo_is_stored_and_replaced_cleanly(): void
    {
        $club = Club::factory()->create();
        $this->payRegistration($club);
        Sanctum::actingAs($club->user);

        $create = $this->postJson("/api/v1/clubs/{$club->id}/officials", [
            'name' => 'Ngozi Eze', 'role' => 'secretary', 'photo' => UploadedFile::fake()->image('a.png'),
        ])->assertCreated();
        $id = $create->json('data.id');
        $oldPath = ClubOfficial::find($id)->photo_path;
        Storage::disk('public')->assertExists($oldPath);

        $this->post("/api/v1/clubs/{$club->id}/officials/{$id}", [
            '_method' => 'PATCH', 'photo' => UploadedFile::fake()->image('b.png'),
        ], ['Accept' => 'application/json'])->assertOk();

        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists(ClubOfficial::find($id)->photo_path);
    }

    public function test_an_exco_id_document_is_stored_privately_and_replaced_cleanly(): void
    {
        $club = Club::factory()->create();
        $this->payRegistration($club);
        Sanctum::actingAs($club->user);

        $create = $this->postJson("/api/v1/clubs/{$club->id}/officials", [
            'name' => 'Ngozi Eze', 'role' => 'secretary',
            'id_document' => UploadedFile::fake()->create('id-a.pdf', 10, 'application/pdf'),
        ])->assertCreated();

        $id = $create->json('data.id');
        $this->assertTrue($create->json('data.has_id_document'));
        $oldPath = ClubOfficial::find($id)->id_document_path;
        Storage::disk('local')->assertExists($oldPath);

        $this->post("/api/v1/clubs/{$club->id}/officials/{$id}", [
            '_method' => 'PATCH', 'id_document' => UploadedFile::fake()->create('id-b.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertOk();

        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists(ClubOfficial::find($id)->id_document_path);

        $this->getJson("/api/v1/clubs/{$club->id}/officials/{$id}/media/id-document/base64")
            ->assertOk()
            ->assertJson(fn ($json) => $json->where('success', true)->where('data', fn ($d) => str_starts_with($d, 'data:application/pdf;base64,'))->etc());
    }

    private function payRegistration(Club $club): void
    {
        Payment::factory()->registration()->create([
            'payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id,
        ]);
    }
}

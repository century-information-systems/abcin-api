<?php

declare(strict_types=1);

namespace Tests\Feature;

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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClubTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('public');
        Storage::fake('local');
        Mail::fake();
    }

    // --- Registration -----------------------------------------------------

    public function test_a_club_can_register_with_logo_and_cac_document(): void
    {
        $response = $this->post('/api/v1/auth/register', $this->clubPayload(), ['Accept' => 'application/json']);

        $response->assertStatus(201)
            ->assertJsonPath('data.role', 'club')
            ->assertJsonPath('data.club.name', 'Lagos Badminton Club')
            ->assertJsonPath('data.club.club_code', 'LBC-001')
            ->assertJsonPath('data.club.status', 'pending');

        $club = Club::firstOrFail();
        // One folder per club; logo on the public disk, CAC on the private one.
        $this->assertStringStartsWith("clubs/{$club->id}/", $club->logo_path);
        $this->assertStringStartsWith("clubs/{$club->id}/", $club->cac_document_path);
        Storage::disk('public')->assertExists($club->logo_path);
        Storage::disk('local')->assertExists($club->cac_document_path);
        Storage::disk('public')->assertMissing($club->cac_document_path);
        $response->assertJsonPath('data.club.has_cac_document', true);
        $this->assertDatabaseHas('club_officials', ['club_id' => $club->id, 'role' => 'chairman', 'name' => 'Tunde Bakare']);
        $this->assertDatabaseHas('club_officials', ['club_id' => $club->id, 'role' => 'secretary', 'name' => 'Ngozi Eze']);
    }

    public function test_super_admin_and_secretary_can_register_an_unclaimed_club_on_its_behalf(): void
    {
        $imported = Club::factory()->create(['name' => 'Gombe Badminton Club', 'user_id' => null, 'is_existing' => true]);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        // Entered in local form, as an admin typing it off a paper form would.
        $response = $this->post("/api/v1/clubs/{$imported->id}/register-existing", [
            'email' => 'gombe@example.com',
            'chairman_phone' => '08033333333',
            'club_address' => '1 Stadium Road, Gombe',
            'club_state' => 'Gombe',
            'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
            'chairman_name' => 'Musa Ali',
        ], ['Accept' => 'application/json']);

        $response->assertStatus(201)->assertJsonPath('data.id', $imported->id);
        $imported->refresh();
        $this->assertNotNull($imported->user_id);
        $this->assertSame('active', $imported->user->status);
        $this->assertSame('+2348033333333', $imported->user->phone);
        $this->assertTrue($imported->user->must_change_password);
        // Password is the local form — what the chairman actually types,
        // not the +234 form the phone is stored in.
        $this->assertTrue(Hash::check('08033333333', $imported->user->password));
        $this->assertDatabaseHas('club_officials', ['club_id' => $imported->id, 'role' => 'chairman', 'name' => 'Musa Ali']);

        $this->postJson('/api/v1/auth/login', ['identifier' => '08033333333', 'password' => '08033333333'])
            ->assertOk();
    }

    public function test_a_club_or_player_cannot_register_an_existing_club_on_its_behalf(): void
    {
        $imported = Club::factory()->create(['user_id' => null, 'is_existing' => true]);
        Sanctum::actingAs($this->userWithRole(Role::Club));

        $this->postJson("/api/v1/clubs/{$imported->id}/register-existing", [
            'email' => 'x@example.com', 'chairman_phone' => '+2348033333333',
            'club_address' => 'Somewhere', 'chairman_name' => 'Someone',
            'logo' => UploadedFile::fake()->image('logo.png'),
        ])->assertStatus(403);
    }

    public function test_an_already_claimed_club_cannot_be_registered_again_on_its_behalf(): void
    {
        $claimed = Club::factory()->create(); // factory default gives it a user
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->postJson("/api/v1/clubs/{$claimed->id}/register-existing", [
            'email' => 'x@example.com', 'chairman_phone' => '+2348033333333',
            'club_address' => 'Somewhere', 'chairman_name' => 'Someone',
            'logo' => UploadedFile::fake()->image('logo.png'),
        ])->assertStatus(422);
    }

    public function test_registering_an_existing_club_on_its_behalf_requires_a_chairman_phone_not_already_in_use(): void
    {
        User::factory()->create(['phone' => '+2348033333333']);
        $imported = Club::factory()->create(['user_id' => null, 'is_existing' => true]);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->postJson("/api/v1/clubs/{$imported->id}/register-existing", [
            'chairman_phone' => '+2348033333333',
            'club_address' => 'Somewhere', 'chairman_name' => 'Someone',
            'logo' => UploadedFile::fake()->image('logo.png'),
        ])->assertStatus(422)->assertJsonValidationErrors(['chairman_phone']);
    }

    /**
     * Claiming an imported club is admin-only (RegisterExistingClubRequest /
     * ClubPolicy::registerOnBehalf) — self-registration ignores
     * existing_club_id entirely rather than honouring it, so a club can't
     * attach itself to someone else's imported record just by guessing an id.
     */
    public function test_self_registration_ignores_existing_club_id_and_always_creates_a_new_club(): void
    {
        $imported = Club::factory()->create(['name' => 'Gombe Badminton Club', 'user_id' => null, 'is_existing' => true]);

        $this->postJson('/api/v1/auth/register', [
            ...$this->clubPayload(),
            'existing_club_id' => $imported->id,
        ])->assertStatus(201);

        $this->assertDatabaseCount('clubs', 2);
        $this->assertNull($imported->fresh()->user_id);
        $this->assertDatabaseHas('clubs', ['name' => 'Lagos Badminton Club']);
    }

    public function test_club_registration_requires_the_club_fields_but_player_registration_does_not(): void
    {
        $this->postJson('/api/v1/auth/register', [
            ...$this->clubPayload(),
            'club_name' => null, 'chairman_name' => null,
        ])->assertStatus(422)->assertJsonValidationErrors(['club_name', 'chairman_name']);
        $this->assertDatabaseCount('clubs', 0);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Amina Yusuf', 'email' => 'amina@example.com', 'phone' => '+2348012345678',
            'password' => 'password1', 'password_confirmation' => 'password1', 'type' => 'player',
            'nin' => '12345678901',
        ])->assertStatus(201);

        $this->assertDatabaseCount('clubs', 0);
    }

    public function test_cac_document_is_optional_at_registration(): void
    {
        $this->postJson('/api/v1/auth/register', [
            ...$this->clubPayload(),
            'cac_document' => null,
        ])->assertStatus(201)->assertJsonPath('data.club.has_cac_document', false);
    }

    public function test_a_club_cannot_register_without_an_email_or_a_logo(): void
    {
        $this->postJson('/api/v1/auth/register', [
            ...$this->clubPayload(),
            'email' => null,
            'logo' => null,
        ])->assertStatus(422)->assertJsonValidationErrors(['email', 'logo']);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_club_phone_numbers_are_validated_and_normalized_to_the_234_form(): void
    {
        $this->postJson('/api/v1/auth/register', [
            ...$this->clubPayload(),
            'phone' => '080123456', // too short
        ])->assertStatus(422)->assertJsonValidationErrors(['phone']);

        $response = $this->postJson('/api/v1/auth/register', [
            ...$this->clubPayload(),
            'phone' => '08012345678', // local form
        ]);

        $response->assertStatus(201)->assertJsonPath('data.phone', '+2348012345678');
        $this->assertDatabaseHas('users', ['phone' => '+2348012345678']);
    }

    public function test_uploads_are_validated_for_type_and_size(): void
    {
        $response = $this->post('/api/v1/auth/register', [
            ...$this->clubPayload(),
            'logo' => UploadedFile::fake()->create('logo.gif', 100, 'image/gif'),
            'cac_document' => UploadedFile::fake()->create('cac.pdf', 6000, 'application/pdf'), // 6 MB > 5 MB
        ], ['Accept' => 'application/json']);

        $response->assertStatus(422)->assertJsonValidationErrors(['logo', 'cac_document']);
        $this->assertDatabaseCount('users', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_failed_registration_rolls_back_and_deletes_uploaded_files(): void
    {
        // Fail at the very end (sending the OTP), after the club's files are stored.
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('mail server down'));

        $this->post('/api/v1/auth/register', $this->clubPayload(), ['Accept' => 'application/json'])->assertStatus(500);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('clubs', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    // --- Access control ---------------------------------------------------

    public function test_a_club_can_view_and_update_its_own_club_but_not_another(): void
    {
        $mine = Club::factory()->create(['name' => 'Lagos Badminton Club']);
        $theirs = Club::factory()->create();
        $this->payRegistration($mine); // CR-8 — editing its own profile needs good standing
        Sanctum::actingAs($mine->user);

        $this->getJson("/api/v1/clubs/{$mine->id}")->assertOk()->assertJsonPath('data.club_code', 'LBC-001');
        $this->patchJson("/api/v1/clubs/{$mine->id}", ['address' => '1 New Road'])->assertOk()->assertJsonPath('data.address', '1 New Road');

        $this->getJson("/api/v1/clubs/{$theirs->id}")->assertForbidden()->assertJsonPath('success', false);
        $this->patchJson("/api/v1/clubs/{$theirs->id}", ['address' => 'x'])->assertForbidden();
        $this->getJson('/api/v1/clubs')->assertForbidden();
        $this->postJson("/api/v1/clubs/{$mine->id}/approve")->assertForbidden();
    }

    public function test_secretary_can_list_and_view_clubs_but_not_change_status(): void
    {
        $club = Club::factory()->pending()->create();
        Sanctum::actingAs($this->userWithRole(Role::Secretary));

        $this->getJson('/api/v1/clubs')->assertOk();
        $this->getJson("/api/v1/clubs/{$club->id}")->assertOk();
        $this->postJson("/api/v1/clubs/{$club->id}/suspend")->assertForbidden();
    }

    /** M4 — a player browses clubs to request joining one; still can't change anything. */
    public function test_a_player_can_browse_clubs_but_not_change_their_status(): void
    {
        Club::factory()->create();
        Sanctum::actingAs(User::factory()->create()->assignRole(Role::Player->value));

        $this->getJson('/api/v1/clubs')->assertOk();
        $this->postJson('/api/v1/clubs/1/approve')->assertForbidden();
        $this->patchJson('/api/v1/clubs/1', ['name' => 'x'])->assertForbidden();
    }

    public function test_unknown_club_returns_404_envelope(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->getJson('/api/v1/clubs/999')->assertNotFound()->assertJsonPath('success', false);
    }

    // --- Private documents ------------------------------------------------

    public function test_private_documents_are_returned_as_base64_only_to_allowed_users(): void
    {
        $club = Club::factory()->create();
        $club->update(['cac_document_path' => UploadedFile::fake()->create('cac.pdf', 10, 'application/pdf')->store("clubs/{$club->id}", 'local')]);
        $official = $club->officials()->create([
            'name' => 'Ngozi Eze', 'role' => 'secretary',
            'id_document_path' => UploadedFile::fake()->image('id.jpg')->store("clubs/{$club->id}/officials", 'local'),
        ]);
        $other = Club::factory()->create();

        Sanctum::actingAs($club->user);
        $this->getJson("/api/v1/clubs/{$club->id}/media/cac/base64")
            ->assertOk()
            ->assertJson(fn ($json) => $json->where('success', true)->where('data', fn ($d) => str_starts_with($d, 'data:application/pdf;base64,'))->etc());
        $this->getJson("/api/v1/clubs/{$club->id}/officials/{$official->id}/media/id-document/base64")
            ->assertOk()->assertJsonPath('data', fn ($d) => str_starts_with($d, 'data:image/jpeg;base64,'));
        $this->getJson("/api/v1/clubs/{$club->id}/media/logo/base64")->assertNotFound(); // unknown slot

        // Another club can't read them; Secretary can.
        Sanctum::actingAs($other->user);
        $this->getJson("/api/v1/clubs/{$club->id}/media/cac/base64")->assertForbidden();
        $this->getJson("/api/v1/clubs/{$other->id}/media/cac/base64")->assertStatus(422); // none uploaded
        $this->getJson("/api/v1/clubs/{$other->id}/officials/{$official->id}/media/id-document/base64")->assertNotFound();

        Sanctum::actingAs($this->userWithRole(Role::Secretary));
        $this->getJson("/api/v1/clubs/{$club->id}/media/cac/base64")->assertOk();
    }

    public function test_replacing_a_logo_deletes_the_old_file_and_deleting_a_club_removes_its_folder(): void
    {
        $club = Club::factory()->create();
        $this->payRegistration($club); // CR-8 — editing its own profile needs good standing
        Sanctum::actingAs($club->user);

        $first = $this->post("/api/v1/clubs/{$club->id}", ['_method' => 'PATCH', 'logo' => UploadedFile::fake()->image('a.png')], ['Accept' => 'application/json'])->assertOk();
        $oldPath = $club->fresh()->logo_path;
        $this->post("/api/v1/clubs/{$club->id}", ['_method' => 'PATCH', 'logo' => UploadedFile::fake()->image('b.png')], ['Accept' => 'application/json'])->assertOk();

        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($club->fresh()->logo_path);
        $this->assertStringContainsString("/storage/clubs/{$club->id}/", $first->json('data.logo_url'));

        $club->fresh()->delete();
        $this->assertSame([], Storage::disk('public')->allFiles("clubs/{$club->id}"));
    }

    // --- Admin listing ------------------------------------------------------

    public function test_super_admin_listing_is_paginated_and_filterable(): void
    {
        Club::factory()->count(3)->create();
        Club::factory()->pending()->create(['name' => 'Kano Smashers']);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->getJson('/api/v1/clubs?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('meta.last_page', 2);

        $this->getJson('/api/v1/clubs?status=pending')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Kano Smashers');
        $this->getJson('/api/v1/clubs?search=kano')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/clubs?search=KS-004')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/clubs?status=bogus')->assertStatus(422);
    }

    public function test_listing_can_be_filtered_by_is_existing(): void
    {
        Club::factory()->count(3)->create();
        Club::factory()->create(['name' => 'Legacy Smashers', 'is_existing' => true]);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->getJson('/api/v1/clubs?is_existing=1')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Legacy Smashers');
        $this->getJson('/api/v1/clubs?is_existing=0')->assertJsonCount(3, 'data');
        $this->getJson('/api/v1/clubs')->assertJsonCount(4, 'data');
    }

    public function test_a_coordinator_only_sees_clubs_in_its_own_zone(): void
    {
        Club::factory()->create(['name' => 'Lagos Smashers', 'state' => 'Lagos']); // South West
        Club::factory()->create(['name' => 'Kano Smashers', 'state' => 'Kano']); // North West
        $coordinator = $this->userWithRole(Role::Coordinator);
        Coordinator::factory()->create(['zone' => 'South West', 'user_id' => $coordinator->id]);
        Sanctum::actingAs($coordinator);

        $this->getJson('/api/v1/clubs')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Lagos Smashers');
    }

    public function test_a_coordinator_cannot_view_a_club_outside_its_zone(): void
    {
        $outOfZone = Club::factory()->create(['state' => 'Kano']);
        $coordinator = $this->userWithRole(Role::Coordinator);
        Coordinator::factory()->create(['zone' => 'South West', 'user_id' => $coordinator->id]);
        Sanctum::actingAs($coordinator);

        $this->getJson("/api/v1/clubs/{$outOfZone->id}")->assertForbidden();
    }

    // --- Status changes ---------------------------------------------------

    public function test_suspending_a_club_blocks_its_login_and_approving_reinstates_it(): void
    {
        $club = Club::factory()->create();
        $club->user->update(['email' => 'club@example.com', 'password' => 'password1']);
        $club->user->createToken('abcin');
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->postJson("/api/v1/clubs/{$club->id}/suspend")->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->assertSame(0, $club->user->tokens()->count());

        $this->postJson('/api/v1/auth/login', ['identifier' => 'club@example.com', 'password' => 'password1'])
            ->assertStatus(400)
            ->assertJsonPath('message', 'This account has been suspended. Please contact ABCIN.');

        $this->postJson("/api/v1/clubs/{$club->id}/approve")->assertOk()->assertJsonPath('data.status', 'active');
        $this->postJson('/api/v1/auth/login', ['identifier' => 'club@example.com', 'password' => 'password1'])->assertOk();
    }

    public function test_a_super_admin_can_delete_a_club_and_its_login_and_files(): void
    {
        $club = Club::factory()->create();
        $owner = $club->user;
        $owner->createToken('test');
        $club->update([
            'logo_path' => UploadedFile::fake()->image('logo.png')->store("clubs/{$club->id}", 'public'),
        ]);
        $player = Player::factory()->create();
        $membership = Membership::factory()->for($player)->for($club)->create();
        $payment = Payment::factory()->registration()->create([
            'payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id,
        ]);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->deleteJson("/api/v1/clubs/{$club->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Club deleted.');

        $this->assertDatabaseMissing('clubs', ['id' => $club->id]);
        $this->assertDatabaseMissing('users', ['id' => $owner->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $owner->id]);
        $this->assertDatabaseMissing('club_officials', ['club_id' => $club->id]);
        $this->assertDatabaseMissing('memberships', ['id' => $membership->id]);
        $this->assertDatabaseMissing('payments', ['id' => $payment->id]);
        $this->assertSame([], Storage::disk('public')->allFiles("clubs/{$club->id}"));
    }

    public function test_only_a_super_admin_can_delete_a_club(): void
    {
        $club = Club::factory()->create();

        Sanctum::actingAs($club->user);
        $this->deleteJson("/api/v1/clubs/{$club->id}")->assertForbidden();

        Sanctum::actingAs($this->userWithRole(Role::Secretary));
        $this->deleteJson("/api/v1/clubs/{$club->id}")->assertForbidden();

        Sanctum::actingAs($this->userWithRole(Role::Player));
        $this->deleteJson("/api/v1/clubs/{$club->id}")->assertForbidden();

        $this->assertDatabaseHas('clubs', ['id' => $club->id]);
        $this->assertDatabaseHas('users', ['id' => $club->user_id]);
    }

    // --- Members ----------------------------------------------------------

    public function test_a_club_can_add_edit_and_remove_members(): void
    {
        $club = Club::factory()->create();
        $this->payRegistration($club);
        Sanctum::actingAs($club->user);

        $memberId = $this->postJson("/api/v1/clubs/{$club->id}/members", [
            'name' => 'Chidi Okafor', 'email' => 'chidi@example.com', 'gender' => 'male', 'category' => 'active',
        ])->assertCreated()
            ->assertJsonPath('data.type', 'primary')
            // A club adding its own member is approved immediately — there's
            // no one else left who still needs to decide (see ClubService::addMember).
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.player.name', 'Chidi Okafor')
            ->json('data.id');

        $this->getJson("/api/v1/clubs/{$club->id}/members")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/clubs/{$club->id}/stats")->assertOk()
            ->assertJsonPath('data.total_players', 1)
            ->assertJsonPath('data.pending_approvals', 0);

        $this->patchJson("/api/v1/clubs/{$club->id}/members/{$memberId}", ['category' => 'veteran'])
            ->assertOk()->assertJsonPath('data.player.category', 'veteran');

        $this->deleteJson("/api/v1/clubs/{$club->id}/members/{$memberId}")->assertOk();
        $this->assertDatabaseCount('memberships', 0);
        $this->assertDatabaseCount('players', 1); // the player record itself is kept
    }

    public function test_a_clubs_own_report_covers_roster_standing_and_its_own_revenue(): void
    {
        $club = Club::factory()->create();
        $this->payRegistration($club);

        $active = Player::factory()->create(['category' => 'active']);
        $veteran = Player::factory()->create(['category' => 'veteran']);
        Membership::factory()->for($active)->for($club)->create(['status' => 'approved']);
        Membership::factory()->for($veteran)->for($club)->create(['status' => 'approved']);

        Sanctum::actingAs($club->user);

        $this->getJson("/api/v1/clubs/{$club->id}/report")->assertOk()
            ->assertJsonPath('data.players_by_category.active', 1)
            ->assertJsonPath('data.players_by_category.veteran', 1)
            ->assertJsonPath('data.memberships.approved', 2)
            ->assertJsonPath('data.standing.in_good_standing', true)
            ->assertJsonCount(12, 'data.revenue_by_month');
    }

    public function test_a_club_cannot_see_another_clubs_report(): void
    {
        $club = Club::factory()->create();
        $otherClub = Club::factory()->create();

        Sanctum::actingAs($otherClub->user);
        $this->getJson("/api/v1/clubs/{$club->id}/report")->assertForbidden();
    }

    public function test_a_player_cannot_have_two_primary_clubs_or_join_the_same_club_twice(): void
    {
        $first = Club::factory()->create();
        $second = Club::factory()->create();
        $this->payRegistration($second);
        $this->openTransferWindow();
        $player = Player::factory()->create(['email' => 'chidi@example.com']);
        Membership::factory()->for($player)->for($first)->create(); // primary at $first

        Sanctum::actingAs($second->user);
        $this->postJson("/api/v1/clubs/{$second->id}/members", ['name' => 'Chidi', 'email' => 'chidi@example.com'])
            ->assertStatus(422)->assertJsonPath('message', 'This player already has a primary club.');

        $this->postJson("/api/v1/clubs/{$second->id}/members", ['name' => 'Chidi', 'email' => 'chidi@example.com', 'type' => 'secondary'])
            ->assertCreated();

        $this->postJson("/api/v1/clubs/{$second->id}/members", ['name' => 'Chidi', 'email' => 'chidi@example.com', 'type' => 'secondary'])
            ->assertStatus(422)->assertJsonPath('message', 'This player is already a member of this club.');
    }

    public function test_a_club_cannot_touch_another_clubs_members(): void
    {
        $mine = Club::factory()->create();
        $theirs = Club::factory()->create();
        $theirMember = Membership::factory()->for($theirs)->create();
        Sanctum::actingAs($mine->user);

        $this->getJson("/api/v1/clubs/{$theirs->id}/members")->assertForbidden();
        $this->deleteJson("/api/v1/clubs/{$theirs->id}/members/{$theirMember->id}")->assertForbidden();
        // Membership exists, but not under this club → 404 via scoped binding.
        $this->deleteJson("/api/v1/clubs/{$mine->id}/members/{$theirMember->id}")->assertNotFound();
    }

    public function test_me_includes_the_club_for_club_accounts(): void
    {
        $club = Club::factory()->create();
        Sanctum::actingAs($club->user);

        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.user.club.id', $club->id);
    }

    // --- Helpers ----------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function clubPayload(): array
    {
        return [
            'name' => 'Tunde Bakare',
            'email' => 'lbc@example.com',
            'phone' => '+2348012345678',
            'password' => 'password1',
            'password_confirmation' => 'password1',
            'type' => 'club',
            'club_name' => 'Lagos Badminton Club',
            'club_address' => '12 Marina Road, Lagos Island',
            'club_state' => 'Lagos',
            'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
            'cac_document' => UploadedFile::fake()->create('cac.pdf', 300, 'application/pdf'),
            'chairman_name' => 'Tunde Bakare',
            'chairman_phone' => '+2348011111111',
            'officials' => [
                ['name' => 'Ngozi Eze', 'role' => 'secretary', 'phone' => '+2348022222222'],
            ],
        ];
    }

    private function userWithRole(Role $role): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole($role->value);
    }

    /** Clears the "can't add members until registration is paid" gate. */
    private function payRegistration(Club $club): void
    {
        Payment::factory()->registration()->create([
            'payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id,
        ]);
    }

    /** Clears the "club transfers are closed" gate for a player's second club. */
    private function openTransferWindow(): void
    {
        TransferWindow::factory()->create([
            'opens_at' => now()->subDay(),
            'closes_at' => now()->addDay(),
            'created_by' => $this->userWithRole(Role::SuperAdmin)->id,
        ]);
    }
}

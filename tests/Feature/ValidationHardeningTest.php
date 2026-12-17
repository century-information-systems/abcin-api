<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Club;
use App\Models\ClubOfficial;
use App\Models\Player;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Covers the phone/email/state rules that were applied inconsistently across
 * FormRequests — each case here failed (or stored a mismatched value) before
 * the fix, so these are regression tests, not restatements of the rules.
 */
class ValidationHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Mail::fake();
    }

    // --- Phone: UpdatePlayerAccountRequest ---------------------------------

    /**
     * The bug this guards: the admin types the number the way a person says
     * it, it was stored verbatim as `08012345678`, and AuthService then looked
     * the login up as `+2348012345678` and never found it — the player could
     * no longer sign in by phone.
     */
    public function test_editing_a_players_login_phone_stores_it_in_the_normalized_form(): void
    {
        $user = User::factory()->create(['phone' => '+2348011112222']);
        $player = Player::factory()->create(['user_id' => $user->id]);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->patchJson("/api/v1/players/{$player->id}/account", [
            'phone' => '0803 444 5566',
        ])->assertOk();

        $this->assertSame('+2348034445566', $user->fresh()->phone);
    }

    public function test_editing_a_players_login_phone_rejects_a_non_nigerian_number(): void
    {
        $player = Player::factory()->create(['user_id' => User::factory()->create()->id]);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->patchJson("/api/v1/players/{$player->id}/account", [
            'phone' => '+1 415 555 0100',
        ])->assertStatus(422)->assertJsonValidationErrors('phone');
    }

    /** Uniqueness must still be checked against the normalized value. */
    public function test_editing_a_players_login_phone_still_catches_a_duplicate_typed_locally(): void
    {
        User::factory()->create(['phone' => '+2348034445566']);
        $player = Player::factory()->create(['user_id' => User::factory()->create()->id]);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->patchJson("/api/v1/players/{$player->id}/account", [
            'phone' => '08034445566',
        ])->assertStatus(422)->assertJsonValidationErrors('phone');
    }

    // --- Phone: RegisterExistingClubRequest officials -----------------------

    /**
     * `officials.*.phone` carried the NigerianPhone rule (which accepts the
     * local form) but was never normalized, so an official ended up stored as
     * `08012345678` on a club whose chairman was stored as `+2348012345678`.
     */
    public function test_registering_an_existing_club_normalizes_every_officials_phone(): void
    {
        Storage::fake('public');
        $club = Club::factory()->create(['is_existing' => true, 'user_id' => null]);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->postJson("/api/v1/clubs/{$club->id}/register-existing", [
            'club_address' => '12 Awolowo Road, Ikoyi',
            'club_state' => 'Lagos',
            'logo' => UploadedFile::fake()->image('crest.jpg'),
            'chairman_name' => 'Bola Adeyemi',
            'chairman_phone' => '08011112222',
            'officials' => [
                ['name' => 'Ngozi Eze', 'role' => 'secretary', 'phone' => '0802 333 4455'],
                ['name' => 'Musa Bello', 'role' => 'treasurer', 'phone' => '08055556677'],
            ],
        ])->assertStatus(201);

        $this->assertSame(
            ['+2348023334455', '+2348055556677'],
            ClubOfficial::query()
                ->where('club_id', $club->id)
                ->whereIn('role', ['secretary', 'treasurer'])
                ->orderBy('role')
                ->pluck('phone')
                ->all(),
        );
    }

    // --- State allow-list ---------------------------------------------------

    public function test_an_imported_club_cannot_confirm_a_state_that_is_not_a_real_one(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['user_id' => $owner->id, 'is_existing' => true, 'state' => null]);
        Sanctum::actingAs($owner);

        $this->patchJson("/api/v1/clubs/{$club->id}/state", ['state' => 'Lagos Island'])
            ->assertStatus(422)->assertJsonValidationErrors('state');

        $this->patchJson("/api/v1/clubs/{$club->id}/state", ['state' => 'Lagos'])->assertOk();
        $this->assertSame('Lagos', $club->fresh()->state);
    }

    /**
     * The FCT in particular: the web app shipped its own states list spelling
     * it "FCT - Abuja" and the seeders used "Abuja (FCT)", neither of which is
     * the canonical App\Support\NigerianStates spelling.
     */
    public function test_the_canonical_fct_spelling_is_accepted_and_the_old_ones_are_not(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['user_id' => $owner->id, 'is_existing' => true, 'state' => null]);
        Sanctum::actingAs($owner);

        foreach (['FCT - Abuja', 'Abuja (FCT)', 'FCT'] as $rejected) {
            $this->patchJson("/api/v1/clubs/{$club->id}/state", ['state' => $rejected])
                ->assertStatus(422)->assertJsonValidationErrors('state');
        }

        $this->patchJson("/api/v1/clubs/{$club->id}/state", ['state' => 'Abuja Federal Capital Territory'])
            ->assertOk();
    }

    public function test_a_coordinator_cannot_be_created_with_an_invalid_state(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $payload = [
            'name' => 'Chidi Okafor',
            'role' => 'Zonal Representative',
            'zone' => 'South East',
            'email' => 'chidi@example.com',
            'phone' => '08012345678',
        ];

        $this->postJson('/api/v1/coordinators', $payload + ['state' => 'FCT - Abuja'])
            ->assertStatus(422)->assertJsonValidationErrors('state');

        $this->postJson('/api/v1/coordinators', $payload + ['state' => 'Enugu'])
            ->assertStatus(201);
    }

    // --- Tournament contact phone + state ------------------------------------

    public function test_a_tournament_rejects_a_malformed_contact_phone_and_an_invented_state(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $payload = [
            'name' => 'Lagos Open',
            'venue' => 'National Stadium',
            'start_date' => now()->addMonths(3)->toDateString(),
            'end_date' => now()->addMonths(3)->addDays(3)->toDateString(),
            'registration_opens_at' => now()->addMonth()->toDateTimeString(),
            'registration_closes_at' => now()->addMonths(2)->toDateTimeString(),
            'fee_model' => 'free',
            'tournament_fee_kobo' => 0,
        ];

        $this->postJson('/api/v1/admin/tournaments', $payload + [
            'contact_phone' => '12345',
            'state' => 'Lagos State',
        ])->assertStatus(422)->assertJsonValidationErrors(['contact_phone', 'state']);

        $this->postJson('/api/v1/admin/tournaments', $payload + [
            'contact_phone' => '08012345678',
            'state' => 'Lagos',
        ])->assertStatus(201);
    }

    private function userWithRole(Role $role): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole($role->value);
    }
}

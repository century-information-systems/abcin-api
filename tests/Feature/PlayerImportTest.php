<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Club;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Player;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlayerImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_a_club_can_import_its_own_roster_once_its_registration_is_paid(): void
    {
        $club = Club::factory()->create();
        $this->payRegistration($club);

        Sanctum::actingAs($club->user);

        $csv = $this->csv([
            ['name' => 'Ada Lovelace', 'phone' => '08011112222', 'category' => 'active'],
            ['name' => 'Chidi Okafor', 'phone' => '08033334444', 'category' => 'veteran'],
        ]);

        $response = $this->post("/api/v1/clubs/{$club->id}/members/import", ['file' => $csv]);

        $response->assertOk()
            ->assertJsonPath('data.created', 2)
            ->assertJsonPath('data.memberships', 2)
            ->assertJsonPath('data.skipped', []);

        $this->assertDatabaseHas('players', ['name' => 'Ada Lovelace', 'phone' => '08011112222', 'category' => 'active']);
        $this->assertSame(2, Membership::where('club_id', $club->id)->where('status', 'approved')->count());
    }

    public function test_an_unpaid_clubs_import_is_blocked_the_same_as_a_single_add(): void
    {
        $club = Club::factory()->create();
        Sanctum::actingAs($club->user);

        $response = $this->post("/api/v1/clubs/{$club->id}/members/import", ['file' => $this->csv([
            ['name' => 'Ada Lovelace', 'phone' => '08011112222', 'category' => 'active'],
        ])]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('players', ['name' => 'Ada Lovelace']);
    }

    public function test_admin_import_matches_existing_clubs_and_creates_pending_unclaimed_ones_for_unknown_names(): void
    {
        $known = Club::factory()->create(['name' => 'Lagos Badminton Club']);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $csv = $this->csv([
            ['name' => 'Ada Lovelace', 'primary_club' => 'LAGOS BC', 'phone' => '08011112222', 'category' => 'active'],
            ['name' => 'Chidi Okafor', 'primary_club' => 'Gombe Badminton Club', 'phone' => '08033334444', 'category' => 'veteran'],
        ]);

        $response = $this->post('/api/v1/players/import', ['file' => $csv]);

        $response->assertOk()->assertJsonPath('data.created', 2);

        // "LAGOS BC" normalizes onto the already-known club, not a new one.
        $this->assertSame(1, Club::where('name', 'Lagos Badminton Club')->count());
        $ada = Player::where('name', 'Ada Lovelace')->firstOrFail();
        $this->assertDatabaseHas('memberships', ['player_id' => $ada->id, 'club_id' => $known->id, 'type' => 'primary', 'status' => 'approved']);

        // The unknown name becomes a new, pending, unclaimed club.
        $gombe = Club::where('name', 'Gombe Badminton Club')->firstOrFail();
        $this->assertNull($gombe->user_id);
        $this->assertSame('pending', $gombe->status->value);
    }

    public function test_a_plain_player_role_cannot_use_the_admin_import_endpoint(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::Player));

        $response = $this->post('/api/v1/players/import', ['file' => $this->csv([
            ['name' => 'Ada Lovelace', 'primary_club' => 'Any Club', 'phone' => '08011112222', 'category' => 'active'],
        ])]);

        $response->assertForbidden();
    }

    public function test_an_imported_player_gets_a_login_account_keyed_by_their_phone_as_password(): void
    {
        $club = Club::factory()->create();
        $this->payRegistration($club);
        Sanctum::actingAs($club->user);

        $this->post("/api/v1/clubs/{$club->id}/members/import", ['file' => $this->csv([
            ['name' => 'Ada Lovelace', 'phone' => '08011112222', 'category' => 'active'],
        ])])->assertOk();

        $player = Player::where('name', 'Ada Lovelace')->firstOrFail();
        $this->assertNotNull($player->user_id);

        $user = User::find($player->user_id);
        $this->assertSame('active', $user->status);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->hasRole('player'));
        $this->assertTrue(Hash::check('08011112222', $user->password));

        $this->postJson('/api/v1/auth/login', ['identifier' => '08011112222', 'password' => '08011112222'])
            ->assertOk();
    }

    public function test_reimporting_the_same_player_does_not_create_a_second_login_account(): void
    {
        $club = Club::factory()->create();
        $this->payRegistration($club);
        Sanctum::actingAs($club->user);

        $row = ['name' => 'Ada Lovelace', 'phone' => '08011112222', 'category' => 'active'];
        $this->post("/api/v1/clubs/{$club->id}/members/import", ['file' => $this->csv([$row])])->assertOk();
        $this->post("/api/v1/clubs/{$club->id}/members/import", ['file' => $this->csv([$row])])->assertOk();

        $this->assertSame(1, User::where('phone', '08011112222')->count());
    }

    public function test_reimporting_the_same_rows_is_idempotent_and_only_reports_matches(): void
    {
        $club = Club::factory()->create();
        $this->payRegistration($club);
        Sanctum::actingAs($club->user);

        $row = ['name' => 'Ada Lovelace', 'phone' => '08011112222', 'category' => 'active'];

        $this->post("/api/v1/clubs/{$club->id}/members/import", ['file' => $this->csv([$row])])->assertOk();
        $second = $this->post("/api/v1/clubs/{$club->id}/members/import", ['file' => $this->csv([$row])]);

        $second->assertOk()
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.matched', 1)
            ->assertJsonPath('data.memberships', 0); // already attached to this club, not duplicated

        $this->assertSame(1, Player::where('phone', '08011112222')->count());
        $this->assertSame(1, Membership::where('club_id', $club->id)->count());
    }

    /** @param  list<array<string, string>>  $rows */
    private function csv(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'import').'.csv';
        $handle = fopen($path, 'w');
        fputcsv($handle, ['name', 'primary_club', 'secondary_club', 'phone', 'category']);

        foreach ($rows as $row) {
            fputcsv($handle, [
                $row['name'] ?? '',
                $row['primary_club'] ?? '',
                $row['secondary_club'] ?? '',
                $row['phone'] ?? '',
                $row['category'] ?? '',
            ]);
        }

        fclose($handle);

        return new UploadedFile($path, 'roster.csv', 'text/csv', null, true);
    }

    private function payRegistration(Club $club): void
    {
        Payment::factory()->registration()->create([
            'payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id,
        ]);
    }

    private function userWithRole(Role $role): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole($role->value);
    }
}

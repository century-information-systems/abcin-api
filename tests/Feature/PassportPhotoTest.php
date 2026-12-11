<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Payment;
use App\Models\Player;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Passport photos on every surface that creates or edits a player: the player's
 * own registration form and the club's roster (add + edit member). Players may
 * register without one; a club may attach one, but never overwrites the photo
 * the player already has.
 *
 * UploadedFile::fake()->create() is used rather than ->image() so the suite still
 * runs on machines without the GD extension — the mimes rule validates the
 * client-supplied mime type, which is what the API cares about here.
 */
class PassportPhotoTest extends TestCase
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

    private function passport(string $name = 'passport.jpg'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 120, 'image/jpeg');
    }

    private function payRegistration(Club $club): void
    {
        Payment::factory()->registration()->create([
            'payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id,
        ]);
    }

    // --- Club roster -------------------------------------------------------

    public function test_a_member_can_be_added_with_a_passport_photo(): void
    {
        $club = Club::factory()->create();
        $this->payRegistration($club);
        Sanctum::actingAs($club->user);

        $response = $this->post("/api/v1/clubs/{$club->id}/members", [
            'name' => 'Chidi Okafor',
            'email' => 'chidi.photo@example.com',
            'gender' => 'male',
            'category' => 'active',
            'photo' => $this->passport(),
        ], ['Accept' => 'application/json']);

        $response->assertCreated();

        $player = Player::where('email', 'chidi.photo@example.com')->firstOrFail();
        $this->assertNotNull($player->photo_path, 'photo_path was not stored');
        $this->assertStringStartsWith("players/{$player->id}/", $player->photo_path);
        Storage::disk('public')->assertExists($player->photo_path);
        // MemberResource nests PlayerResource, so the roster can render the photo.
        $this->assertNotNull($response->json('data.player.photo_url'), 'photo_url missing from member payload');
    }

    public function test_adding_a_member_does_not_overwrite_a_passport_the_player_already_has(): void
    {
        $club = Club::factory()->create();
        $this->payRegistration($club);
        $player = Player::factory()->create([
            'email' => 'existing.photo@example.com',
            'photo_path' => 'players/99/own.jpg',
        ]);
        Storage::disk('public')->put('players/99/own.jpg', 'x');

        Sanctum::actingAs($club->user);
        $this->post("/api/v1/clubs/{$club->id}/members", [
            'name' => $player->name,
            'email' => $player->email,
            'type' => 'primary',
            'photo' => $this->passport('other.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->assertSame('players/99/own.jpg', $player->fresh()->photo_path);
    }

    public function test_editing_a_member_replaces_and_deletes_the_old_passport(): void
    {
        $club = Club::factory()->create();
        $this->payRegistration($club);
        Sanctum::actingAs($club->user);

        $memberId = $this->post("/api/v1/clubs/{$club->id}/members", [
            'name' => 'Chidi Okafor',
            'email' => 'chidi.edit@example.com',
            'photo' => $this->passport('first.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        $player = Player::where('email', 'chidi.edit@example.com')->firstOrFail();
        $first = $player->photo_path;
        Storage::disk('public')->assertExists($first);

        // A file-less PATCH cannot carry the upload, so the web sends multipart
        // POST with a spoofed _method — the same shape as here.
        $this->post("/api/v1/clubs/{$club->id}/members/{$memberId}", [
            '_method' => 'PATCH',
            'category' => 'veteran',
            'photo' => $this->passport('second.jpg'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.player.category', 'veteran');

        $player->refresh();
        $this->assertNotSame($first, $player->photo_path);
        Storage::disk('public')->assertExists($player->photo_path);
        Storage::disk('public')->assertMissing($first);
    }

    public function test_a_passport_that_is_not_an_image_is_rejected(): void
    {
        $club = Club::factory()->create();
        $this->payRegistration($club);
        Sanctum::actingAs($club->user);

        $this->post("/api/v1/clubs/{$club->id}/members", [
            'name' => 'Chidi Okafor',
            'email' => 'chidi.bad@example.com',
            'photo' => UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('photo');
    }

    // --- Player self-registration -----------------------------------------

    public function test_a_player_can_register_with_a_passport_photo(): void
    {
        $this->post('/api/v1/auth/register', [
            'name' => 'Jane Doe',
            'email' => 'jane.photo@example.com',
            'phone' => '+2348011122333',
            'password' => 'password1',
            'password_confirmation' => 'password1',
            'type' => 'player',
            'nin' => '12345000001',
            'gender' => 'female',
            'date_of_birth' => '1998-06-15',
            'photo' => $this->passport('jane.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $player = Player::where('email', 'jane.photo@example.com')->firstOrFail();
        $this->assertStringStartsWith("players/{$player->id}/", (string) $player->photo_path);
        Storage::disk('public')->assertExists($player->photo_path);
    }

    public function test_a_player_registration_without_a_passport_is_still_accepted(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Jane Doe',
            'email' => 'jane.nophoto@example.com',
            'phone' => '+2348011122334',
            'password' => 'password1',
            'password_confirmation' => 'password1',
            'type' => 'player',
            'nin' => '12345000002',
        ])->assertCreated();

        $this->assertNull(Player::where('email', 'jane.nophoto@example.com')->firstOrFail()->photo_path);
    }

    public function test_a_club_registration_still_ignores_the_player_photo_field(): void
    {
        Storage::fake('local');

        $this->post('/api/v1/auth/register', [
            'name' => 'Lagos Badminton Club',
            'email' => 'club.photo@example.com',
            'phone' => '+2348011122335',
            'password' => 'password1',
            'password_confirmation' => 'password1',
            'type' => 'club',
            'club_name' => 'Lagos Badminton Club',
            'club_address' => '12 Marina Road, Lagos Island',
            'logo' => $this->passport('logo.jpg'),
            'chairman_name' => 'Tunde Bakare',
        ], ['Accept' => 'application/json'])->assertCreated();
    }
}

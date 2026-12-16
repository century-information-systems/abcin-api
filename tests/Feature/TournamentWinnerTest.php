<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\User;
use App\Support\TournamentEventCatalog;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Local/international scope, and recording the champion of a tournament —
 * including one that ran before ABCIN used this system and so has no
 * entries, no draw and no match rows to derive a winner from.
 */
class TournamentWinnerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Mail::fake();
        Storage::fake('public');
    }

    // --- Scope ---------------------------------------------------------------

    public function test_a_tournament_is_local_unless_it_says_otherwise(): void
    {
        Sanctum::actingAs($this->admin());

        $id = $this->postJson('/api/v1/admin/tournaments', $this->payload())
            ->assertStatus(201)->json('data.id');

        $this->assertSame('local', Tournament::find($id)->scope);
    }

    public function test_a_tournament_can_be_created_as_international_and_changed_later(): void
    {
        Sanctum::actingAs($this->admin());

        $id = $this->postJson('/api/v1/admin/tournaments', $this->payload(['scope' => 'international']))
            ->assertStatus(201)->json('data.id');
        $this->assertSame('international', Tournament::find($id)->scope);

        $this->patchJson("/api/v1/admin/tournaments/{$id}", $this->payload(['scope' => 'local']))->assertOk();
        $this->assertSame('local', Tournament::find($id)->scope);
    }

    public function test_an_invented_scope_is_rejected(): void
    {
        Sanctum::actingAs($this->admin());

        $this->postJson('/api/v1/admin/tournaments', $this->payload(['scope' => 'continental']))
            ->assertStatus(422)->assertJsonValidationErrors('scope');
    }

    public function test_the_public_list_carries_the_scope_so_it_can_be_filtered(): void
    {
        $this->makeTournament(['status' => 'published', 'scope' => 'international']);

        $this->getJson('/api/v1/tournaments')
            ->assertOk()
            ->assertJsonPath('data.0.scope', 'international');
    }

    // --- Completing a historical tournament -----------------------------------

    /**
     * The gate this covers: complete() used to demand a closed registration
     * and a finished draw for every event. A championship from 2019 being
     * typed into the archive has neither, so it could never be completed and
     * therefore never have its champion recorded.
     */
    public function test_a_past_tournament_with_no_entries_can_be_completed(): void
    {
        Sanctum::actingAs($this->admin());
        $tournament = $this->makeTournament(['status' => 'published', 'registration_closed_at' => null]);

        $this->postJson("/api/v1/admin/tournaments/{$tournament->id}/complete")->assertOk();

        $this->assertSame('completed', $tournament->fresh()->status);
    }

    public function test_a_past_tournament_must_still_be_published_first(): void
    {
        Sanctum::actingAs($this->admin());
        $tournament = $this->makeTournament(['status' => 'draft']);

        $this->postJson("/api/v1/admin/tournaments/{$tournament->id}/complete")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Publish the tournament before completing it.');
    }

    // --- Winners ---------------------------------------------------------------

    public function test_an_admin_records_a_champion_with_a_photo(): void
    {
        Sanctum::actingAs($this->admin());
        $tournament = $this->makeTournament(['status' => 'completed']);

        $response = $this->post("/api/v1/admin/tournaments/{$tournament->id}/winners", [
            'player_name' => 'Amina Yusuf',
            'club_name' => 'Lagos Badminton Club',
            'photo' => UploadedFile::fake()->image('champion.jpg'),
        ])->assertStatus(201);

        $this->assertSame('Amina Yusuf', $response->json('data.player_name'));
        $this->assertSame(1, $response->json('data.position'));
        $this->assertNotNull($response->json('data.photo_url'));
        Storage::disk('public')->assertExists($tournament->winners()->first()->photo_path);
    }

    /** An international champion is not in the ABCIN registry. */
    public function test_a_champion_needs_no_linked_player_record(): void
    {
        Sanctum::actingAs($this->admin());
        $tournament = $this->makeTournament(['status' => 'completed', 'scope' => 'international']);

        $this->postJson("/api/v1/admin/tournaments/{$tournament->id}/winners", [
            'player_name' => 'Lee Chong Wei',
            'club_name' => 'Malaysia',
        ])->assertStatus(201)->assertJsonPath('data.player_id', null);
    }

    public function test_a_champion_can_be_linked_to_an_abcin_player(): void
    {
        Sanctum::actingAs($this->admin());
        $tournament = $this->makeTournament(['status' => 'completed']);
        $player = Player::factory()->create();

        $this->postJson("/api/v1/admin/tournaments/{$tournament->id}/winners", [
            'player_name' => $player->name,
            'player_id' => $player->id,
        ])->assertStatus(201)->assertJsonPath('data.player_id', $player->id);
    }

    public function test_a_winner_cannot_be_filed_under_another_tournaments_event(): void
    {
        Sanctum::actingAs($this->admin());
        $tournament = $this->makeTournament(['status' => 'completed']);
        $other = $this->makeTournament(['status' => 'completed']);
        $foreignEvent = $other->events()->create(
            TournamentEventCatalog::all()['active_men_singles'] + ['code' => 'active_men_singles', 'format' => 'single_elim', 'capacity' => 32, 'fee_kobo' => 0],
        );

        $this->postJson("/api/v1/admin/tournaments/{$tournament->id}/winners", [
            'player_name' => 'Amina Yusuf',
            'tournament_event_id' => $foreignEvent->id,
        ])->assertStatus(422)->assertJsonValidationErrors('tournament_event_id');
    }

    public function test_a_winner_needs_a_name(): void
    {
        Sanctum::actingAs($this->admin());
        $tournament = $this->makeTournament(['status' => 'completed']);

        $this->postJson("/api/v1/admin/tournaments/{$tournament->id}/winners", ['club_name' => 'Lagos BC'])
            ->assertStatus(422)->assertJsonValidationErrors('player_name');
    }

    public function test_a_winner_can_be_edited_and_removed(): void
    {
        Sanctum::actingAs($this->admin());
        $tournament = $this->makeTournament(['status' => 'completed']);
        $winner = $tournament->winners()->create(['player_name' => 'Wrong Name']);

        $this->patchJson("/api/v1/admin/tournament-winners/{$winner->id}", ['player_name' => 'Amina Yusuf'])
            ->assertOk()->assertJsonPath('data.player_name', 'Amina Yusuf');

        $this->deleteJson("/api/v1/admin/tournament-winners/{$winner->id}")->assertOk();
        $this->assertSame(0, $tournament->winners()->count());
    }

    public function test_winners_appear_on_the_public_tournament_without_a_new_endpoint(): void
    {
        $tournament = $this->makeTournament(['status' => 'completed']);
        $tournament->winners()->create(['player_name' => 'Amina Yusuf', 'club_name' => 'Lagos BC']);

        $this->getJson("/api/v1/tournaments/{$tournament->slug}")
            ->assertOk()
            ->assertJsonPath('data.winners.0.player_name', 'Amina Yusuf');
    }

    public function test_a_player_cannot_record_winners(): void
    {
        Sanctum::actingAs(User::factory()->create(['status' => 'active'])->assignRole(Role::Player->value));
        $tournament = $this->makeTournament(['status' => 'completed']);

        $this->postJson("/api/v1/admin/tournaments/{$tournament->id}/winners", ['player_name' => 'Amina Yusuf'])
            ->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Lagos Open '.fake()->unique()->numberBetween(1, 99999),
            'venue' => 'National Stadium',
            'start_date' => now()->addMonths(3)->toDateString(),
            'end_date' => now()->addMonths(3)->addDays(3)->toDateString(),
            'registration_opens_at' => now()->addMonth()->toDateTimeString(),
            'registration_closes_at' => now()->addMonths(2)->toDateTimeString(),
            'fee_model' => 'free',
            'tournament_fee_kobo' => 0,
            ...$overrides,
        ];
    }

    /**
     * Built directly rather than through the API: most of these cases need a
     * tournament in a state the create endpoint will not produce (completed,
     * or dated in the past).
     *
     * @param  array<string, mixed>  $overrides
     */
    private function makeTournament(array $overrides = []): Tournament
    {
        $name = 'Archive Open '.fake()->unique()->numberBetween(1, 99999);

        return Tournament::create([
            'name' => $name,
            'slug' => Str::slug($name),
            'venue' => 'National Stadium',
            'start_date' => now()->subYears(2)->toDateString(),
            'end_date' => now()->subYears(2)->addDays(3)->toDateString(),
            'registration_opens_at' => now()->subYears(2)->subMonths(2),
            'registration_closes_at' => now()->subYears(2)->subMonth(),
            'fee_model' => 'free',
            'tournament_fee_kobo' => 0,
            'created_by' => $this->admin()->id,
            ...$overrides,
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole(Role::SuperAdmin->value);
    }
}

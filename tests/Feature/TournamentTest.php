<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\BracketMatch;
use App\Models\Membership;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\User;
use App\Services\Paystack\PaystackClient;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TournamentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TournamentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::SuperAdmin->value);

        return $user;
    }

    private function player(string $gender = 'male', string $birth = '2000-01-01'): Player
    {
        $user = User::factory()->create();
        $user->assignRole(Role::Player->value);

        $player = Player::factory()->create(['user_id' => $user->id, 'gender' => $gender, 'date_of_birth' => $birth, 'verified_at' => now(), 'status' => 'active']);
        Membership::factory()->for($player)->create();

        return $player;
    }

    private function payload(): array
    {
        return [
            'name' => 'Lagos Open 2027', 'venue' => 'Lagos Hall', 'start_date' => '2027-07-18', 'end_date' => '2027-07-20',
            'registration_opens_at' => '2026-01-01 00:00:00', 'registration_closes_at' => '2027-07-17 23:59:00',
            'fee_model' => 'free', 'tournament_fee_kobo' => 0, 'max_events_per_player' => 2,
            'events' => [['code' => 'active_men_singles', 'format' => 'single_elim', 'capacity' => 2, 'fee_kobo' => 0]],
        ];
    }

    public function test_player_without_approved_club_cannot_enter(): void
    {
        Sanctum::actingAs($this->admin());
        $id = $this->postJson('/api/v1/admin/tournaments', $this->payload())->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/tournaments/{$id}/publish")->assertOk();
        $event = TournamentEvent::where('tournament_id', $id)->firstOrFail();
        $player = $this->player();
        $player->memberships()->delete();

        Sanctum::actingAs($player->user);
        $this->postJson("/api/v1/tournament-events/{$event->id}/enter")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Every entrant must belong to an approved club before entering a tournament.');
    }

    public function test_development_tournaments_have_events_and_banners_and_seed_idempotently(): void
    {
        Storage::fake('public');
        $this->admin();
        $this->seed(TournamentSeeder::class);
        $this->seed(TournamentSeeder::class);

        $this->assertSame(4, Tournament::count());
        foreach (Tournament::with('events')->get() as $tournament) {
            $this->assertCount(3, $tournament->events);
            $this->assertNotNull($tournament->banner_path);
            Storage::disk('public')->assertExists($tournament->banner_path);
        }
    }

    public function test_admin_creates_draft_and_public_cannot_see_it_until_published(): void
    {
        Sanctum::actingAs($this->admin());
        $id = $this->postJson('/api/v1/admin/tournaments', $this->payload())->assertCreated()->json('data.id');
        $this->assertDatabaseHas('tournament_events', ['tournament_id' => $id, 'code' => 'active_men_singles']);
        $this->getJson('/api/v1/tournaments')->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/admin/tournaments/{$id}/publish")->assertOk();
        $this->getJson('/api/v1/tournaments')->assertJsonCount(1, 'data');
    }

    public function test_players_cannot_manage_tournaments_and_catalog_has_sixteen_events(): void
    {
        $player = $this->player();
        Sanctum::actingAs($player->user);
        $this->postJson('/api/v1/admin/tournaments', $this->payload())->assertForbidden();
        $catalog = $this->getJson('/api/v1/tournament-events/catalog')->assertOk()->json('data');
        $this->assertCount(16, $catalog);
    }

    public function test_player_registers_and_capacity_creates_waitlist(): void
    {
        Sanctum::actingAs($this->admin());
        $id = $this->postJson('/api/v1/admin/tournaments', $this->payload())->json('data.id');
        $this->postJson("/api/v1/admin/tournaments/{$id}/publish")->assertOk();
        $event = Tournament::findOrFail($id)->events()->firstOrFail();
        foreach (range(1, 3) as $index) {
            $player = $this->player();
            Sanctum::actingAs($player->user);
            $response = $this->postJson("/api/v1/tournament-events/{$event->id}/enter")->assertCreated();
            $this->assertSame($index === 3 ? 'waitlisted' : 'pending_review', $response->json('data.status'));
        }
    }

    /**
     * Superseded by test_admin_entries_list_carries_each_entrants_club_but_not_their_nin,
     * which covers the same scenario against the richer nested player/partner
     * shape TournamentController::entries() now returns (merge of #3 and #4).
     * Kept as a second, independent check of the same club-is-present guarantee.
     */
    public function test_admin_entries_include_player_club(): void
    {
        $admin = $this->admin();
        Sanctum::actingAs($admin);
        $id = $this->postJson('/api/v1/admin/tournaments', $this->payload())->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/tournaments/{$id}/publish")->assertOk();
        $event = Tournament::findOrFail($id)->events()->firstOrFail();
        $player = $this->player();
        $clubName = $player->memberships()->firstOrFail()->club->name;

        Sanctum::actingAs($player->user);
        $this->postJson("/api/v1/tournament-events/{$event->id}/enter")->assertCreated();

        Sanctum::actingAs($admin);
        $this->getJson("/api/v1/admin/tournaments/{$id}/entries")
            ->assertOk()
            ->assertJsonPath('data.0.player.club.name', $clubName);
    }

    public function test_doubles_requires_partner_acceptance_and_mixed_pair(): void
    {
        Sanctum::actingAs($this->admin());
        $payload = $this->payload();
        $payload['events'] = [['code' => 'active_mixed_doubles', 'format' => 'round_robin', 'capacity' => null, 'fee_kobo' => 0]];
        $id = $this->postJson('/api/v1/admin/tournaments', $payload)->json('data.id');
        $this->postJson("/api/v1/admin/tournaments/{$id}/publish")->assertOk();
        $event = Tournament::findOrFail($id)->events()->firstOrFail();
        $first = $this->player();
        $partner = $this->player('female');
        Sanctum::actingAs($first->user);
        $entryId = $this->postJson("/api/v1/tournament-events/{$event->id}/enter", ['partner_id' => $partner->id])->assertCreated()->json('data.id');
        Sanctum::actingAs($partner->user);
        $this->postJson("/api/v1/event-entries/{$entryId}/accept")->assertOk()->assertJsonPath('data.status', 'pending_review');
    }

    public function test_approved_entries_generate_a_draw_with_byes_and_scoring_advances(): void
    {
        Sanctum::actingAs($this->admin());
        $payload = $this->payload();
        $payload['events'][0]['capacity'] = null;
        $id = $this->postJson('/api/v1/admin/tournaments', $payload)->json('data.id');
        $this->postJson("/api/v1/admin/tournaments/{$id}/publish")->assertOk();
        $event = Tournament::findOrFail($id)->events()->firstOrFail();
        $entries = [];
        foreach (range(1, 3) as $_) {
            $player = $this->player();
            Sanctum::actingAs($player->user);
            $entries[] = $this->postJson("/api/v1/tournament-events/{$event->id}/enter")->assertCreated()->json('data.id');
        }
        Sanctum::actingAs($this->admin());
        foreach ($entries as $entryId) {
            $this->patchJson("/api/v1/admin/event-entries/{$entryId}/review", ['decision' => 'approve'])->assertOk();
        }
        $this->postJson("/api/v1/admin/tournaments/{$id}/close-registration")->assertOk();
        $draw = $this->postJson("/api/v1/admin/tournament-events/{$event->id}/bracket", ['seeding' => 'manual'])->assertCreated()->json('data');
        $this->assertCount(3, $draw['matches']);
        $this->assertCount(1, array_filter($draw['matches'], fn ($match) => $match['is_bye']));
        $played = collect($draw['matches'])->first(fn ($match) => $match['round'] === 1 && ! $match['is_bye']);
        $this->patchJson('/api/v1/admin/bracket-matches/'.$played['id'].'/result', ['winner_entry_id' => $played['entry_a_id'], 'score' => '21-18, 21-15', 'outcome' => 'played'])->assertOk();
        $this->assertDatabaseCount('game_results', 1);
        $this->assertDatabaseCount('match_results', 0);
        $this->assertDatabaseHas('bracket_matches', ['round' => 2, 'winner_entry_id' => null, 'entry_b_id' => $played['entry_a_id']]);
        $this->patchJson('/api/v1/admin/bracket-matches/'.$played['id'].'/correction', ['reason' => 'Score entered incorrectly'])->assertOk();
        $this->assertDatabaseCount('game_results', 0);
        $this->assertDatabaseHas('bracket_matches', ['round' => 2, 'entry_a_id' => $draw['matches'][0]['winner_entry_id'], 'entry_b_id' => null]);
    }

    public function test_paid_entry_needs_verified_payment_before_review(): void
    {
        Sanctum::actingAs($this->admin());
        $payload = $this->payload();
        $payload['fee_model'] = 'per_event';
        $payload['events'][0]['fee_kobo'] = 500000;
        $id = $this->postJson('/api/v1/admin/tournaments', $payload)->json('data.id');
        $this->postJson("/api/v1/admin/tournaments/{$id}/publish")->assertOk();
        $event = Tournament::findOrFail($id)->events()->firstOrFail();
        $player = $this->player();
        Sanctum::actingAs($player->user);
        $entry = $this->postJson("/api/v1/tournament-events/{$event->id}/enter")->assertCreated()->json('data');
        $this->assertSame('payment_due', $entry['status']);
        Sanctum::actingAs($this->admin());
        $this->patchJson('/api/v1/admin/event-entries/'.$entry['id'].'/review', ['decision' => 'approve'])->assertStatus(422);

        $fake = \Mockery::mock(PaystackClient::class);
        $fake->shouldReceive('initializeTransaction')->once()->andReturn(['authorization_url' => 'https://paystack.test/checkout']);
        $fake->shouldReceive('verifyTransaction')->once()->andReturnUsing(fn ($reference) => ['status' => 'success', 'reference' => $reference, 'amount' => 500000]);
        $this->app->instance(PaystackClient::class, $fake);
        Sanctum::actingAs($player->user);
        $payment = $this->postJson('/api/v1/event-entries/'.$entry['id'].'/pay', ['callback_url' => 'https://web.test/payments/tournament-callback'])->assertOk()->json('data.payment_id');
        $this->postJson("/api/v1/tournament-payments/{$payment}/verify")->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertDatabaseHas('event_entries', ['id' => $entry['id'], 'status' => 'pending_review']);
        Sanctum::actingAs($this->admin());
        $this->patchJson('/api/v1/admin/event-entries/'.$entry['id'].'/review', ['decision' => 'approve'])->assertOk();
    }

    public function test_double_elimination_drops_first_round_losers(): void
    {
        Sanctum::actingAs($this->admin());
        $payload = $this->payload();
        $payload['events'][0]['capacity'] = null;
        $payload['events'][0]['format'] = 'double_elim';
        $id = $this->postJson('/api/v1/admin/tournaments', $payload)->json('data.id');
        $this->postJson("/api/v1/admin/tournaments/{$id}/publish");
        $event = Tournament::findOrFail($id)->events()->firstOrFail();
        foreach (range(1, 4) as $_) {
            $player = $this->player();
            Sanctum::actingAs($player->user);
            $entryId = $this->postJson("/api/v1/tournament-events/{$event->id}/enter")->json('data.id');
            Sanctum::actingAs($this->admin());
            $this->patchJson("/api/v1/admin/event-entries/{$entryId}/review", ['decision' => 'approve'])->assertOk();
        }
        $this->postJson("/api/v1/admin/tournaments/{$id}/close-registration")->assertOk();
        $draw = $this->postJson("/api/v1/admin/tournament-events/{$event->id}/bracket", ['seeding' => 'manual'])->assertCreated()->json('data');
        $first = collect($draw['matches'])->first(fn ($m) => $m['side'] === 'winners' && $m['round'] === 1);
        $this->patchJson('/api/v1/admin/bracket-matches/'.$first['id'].'/result', ['winner_entry_id' => $first['entry_a_id'], 'score' => '21-18, 21-15', 'outcome' => 'played'])->assertOk();
        $this->assertDatabaseHas('bracket_matches', ['id' => $first['loser_next_match_id'], 'entry_a_id' => $first['entry_b_id']]);
    }

    public function test_round_robin_schedules_every_pair_and_seeds_knockout(): void
    {
        Sanctum::actingAs($this->admin());
        $payload = $this->payload();
        $payload['events'][0]['capacity'] = null;
        $payload['events'][0]['format'] = 'round_robin';
        $id = $this->postJson('/api/v1/admin/tournaments', $payload)->json('data.id');
        $this->postJson("/api/v1/admin/tournaments/{$id}/publish");
        $event = Tournament::findOrFail($id)->events()->firstOrFail();
        foreach (range(1, 4) as $_) {
            $player = $this->player();
            Sanctum::actingAs($player->user);
            $entryId = $this->postJson("/api/v1/tournament-events/{$event->id}/enter")->json('data.id');
            Sanctum::actingAs($this->admin());
            $this->patchJson("/api/v1/admin/event-entries/{$entryId}/review", ['decision' => 'approve'])->assertOk();
        }
        $this->postJson("/api/v1/admin/tournaments/{$id}/close-registration")->assertOk();
        $draw = $this->postJson("/api/v1/admin/tournament-events/{$event->id}/bracket", ['seeding' => 'manual'])->assertCreated()->json('data');
        $this->assertCount(6, $draw['matches']);
        foreach ($draw['matches'] as $match) {
            $this->patchJson('/api/v1/admin/bracket-matches/'.$match['id'].'/result', ['winner_entry_id' => $match['entry_a_id'], 'score' => '21-18, 21-15', 'outcome' => 'played'])->assertOk();
        }
        $this->postJson('/api/v1/admin/brackets/'.$draw['bracket']['id'].'/seed-knockout')->assertOk()->assertJsonPath('data.bracket.knockout_seeded', true);
    }

    public function test_age_event_limit_and_waitlist_promotion_are_enforced(): void
    {
        Sanctum::actingAs($this->admin());
        $payload = $this->payload();
        $payload['events'] = [
            ['code' => 'active_u15_singles', 'format' => 'single_elim', 'capacity' => 2, 'fee_kobo' => 0],
            ['code' => 'active_u17_singles', 'format' => 'single_elim', 'capacity' => null, 'fee_kobo' => 0],
        ];
        $payload['max_events_per_player'] = 1;
        $id = $this->postJson('/api/v1/admin/tournaments', $payload)->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/tournaments/{$id}/publish")->assertOk();
        $first = Tournament::findOrFail($id)->events()->where('code', 'active_u15_singles')->firstOrFail();
        $second = Tournament::findOrFail($id)->events()->where('code', 'active_u17_singles')->firstOrFail();
        $tooOld = $this->player('male', '2010-01-01');
        Sanctum::actingAs($tooOld->user);
        $this->postJson("/api/v1/tournament-events/{$first->id}/enter")->assertStatus(422);
        $ids = [];
        foreach (range(1, 3) as $_) {
            $player = $this->player('female', '2014-01-01');
            Sanctum::actingAs($player->user);
            $ids[] = $this->postJson("/api/v1/tournament-events/{$first->id}/enter")->assertCreated()->json('data.id');
            if (count($ids) === 1) {
                $this->postJson("/api/v1/tournament-events/{$second->id}/enter")->assertStatus(422);
            }
        }
        Sanctum::actingAs($this->admin());
        $this->patchJson('/api/v1/admin/event-entries/'.$ids[0].'/review', ['decision' => 'reject', 'reason' => 'Ineligible documentation'])->assertOk();
        $this->assertDatabaseHas('event_entries', ['id' => $ids[2], 'status' => 'pending_review']);
    }

    public function test_paid_doubles_requires_both_partners_to_pay(): void
    {
        Sanctum::actingAs($this->admin());
        $payload = $this->payload();
        $payload['fee_model'] = 'per_event';
        $payload['events'] = [['code' => 'active_mixed_doubles', 'format' => 'single_elim', 'capacity' => null, 'fee_kobo' => 250000]];
        $id = $this->postJson('/api/v1/admin/tournaments', $payload)->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/tournaments/{$id}/publish");
        $event = Tournament::findOrFail($id)->events()->firstOrFail();
        $a = $this->player('male');
        $b = $this->player('female');
        Sanctum::actingAs($a->user);
        $entryId = $this->postJson("/api/v1/tournament-events/{$event->id}/enter", ['partner_id' => $b->id])->assertCreated()->json('data.id');
        Sanctum::actingAs($b->user);
        $this->postJson("/api/v1/event-entries/{$entryId}/accept")->assertOk()->assertJsonPath('data.status', 'payment_due');
        $fake = \Mockery::mock(PaystackClient::class);
        $fake->shouldReceive('initializeTransaction')->twice()->andReturn(['authorization_url' => 'https://paystack.test/checkout']);
        $fake->shouldReceive('verifyTransaction')->twice()->andReturnUsing(fn ($reference) => ['status' => 'success', 'reference' => $reference, 'amount' => 250000]);
        $this->app->instance(PaystackClient::class, $fake);
        foreach ([$a, $b] as $index => $player) {
            Sanctum::actingAs($player->user);
            $paymentId = $this->postJson("/api/v1/event-entries/{$entryId}/pay", ['callback_url' => 'https://web.test/payments/tournament-callback'])->assertOk()->json('data.payment_id');
            $this->postJson("/api/v1/tournament-payments/{$paymentId}/verify")->assertOk();
            $this->assertDatabaseHas('event_entries', ['id' => $entryId, 'status' => $index === 0 ? 'payment_due' : 'pending_review']);
        }
    }

    public function test_six_entry_double_elimination_can_reach_grand_final(): void
    {
        Sanctum::actingAs($this->admin());
        $payload = $this->payload();
        $payload['events'][0]['capacity'] = null;
        $payload['events'][0]['format'] = 'double_elim';
        $id = $this->postJson('/api/v1/admin/tournaments', $payload)->json('data.id');
        $this->postJson("/api/v1/admin/tournaments/{$id}/publish");
        $event = Tournament::findOrFail($id)->events()->firstOrFail();
        foreach (range(1, 6) as $_) {
            $player = $this->player();
            Sanctum::actingAs($player->user);
            $entryId = $this->postJson("/api/v1/tournament-events/{$event->id}/enter")->json('data.id');
            Sanctum::actingAs($this->admin());
            $this->patchJson("/api/v1/admin/event-entries/{$entryId}/review", ['decision' => 'approve'])->assertOk();
        }
        $this->postJson("/api/v1/admin/tournaments/{$id}/close-registration");
        $draw = $this->postJson("/api/v1/admin/tournament-events/{$event->id}/bracket", ['seeding' => 'manual'])->assertCreated()->json('data');
        for ($step = 0; $step < 30; $step++) {
            $match = BracketMatch::where('bracket_id', $draw['bracket']['id'])->whereNull('winner_entry_id')->whereNotNull('entry_a_id')->whereNotNull('entry_b_id')->orderBy('id')->first();
            if (! $match) {
                break;
            }
            $this->patchJson('/api/v1/admin/bracket-matches/'.$match->id.'/result', ['winner_entry_id' => $match->entry_a_id, 'score' => '21-18, 21-15', 'outcome' => 'played'])->assertOk();
        }
        $this->assertDatabaseHas('bracket_matches', ['bracket_id' => $draw['bracket']['id'], 'side' => 'grand_final']);
        $this->assertNotNull(BracketMatch::where('bracket_id', $draw['bracket']['id'])->where('side', 'grand_final')->firstOrFail()->winner_entry_id);
    }

    public function test_admin_entries_list_carries_each_entrants_club_but_not_their_nin(): void
    {
        Sanctum::actingAs($this->admin());
        $id = $this->postJson('/api/v1/admin/tournaments', $this->payload())->json('data.id');
        $this->postJson("/api/v1/admin/tournaments/{$id}/publish")->assertOk();
        $event = Tournament::findOrFail($id)->events()->firstOrFail();
        $player = $this->player();
        Sanctum::actingAs($player->user);
        $this->postJson("/api/v1/tournament-events/{$event->id}/enter")->assertCreated();

        Sanctum::actingAs($this->admin());
        $entry = $this->getJson("/api/v1/admin/tournaments/{$id}/entries")->assertOk()->json('data.0');

        $this->assertSame($player->name, $entry['player']['name']);
        $this->assertSame($player->primaryClub()->name, $entry['player']['club']['name']);
        $this->assertSame($event->id, $entry['event']['id']);
        $this->assertArrayHasKey('created_at', $entry);
        $this->assertArrayNotHasKey('nin', $entry['player']);
    }
}

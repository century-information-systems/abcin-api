<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClubStatus;
use App\Enums\MembershipStatus;
use App\Enums\MembershipType;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Models\Club;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Player;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\Paystack\PaystackClient;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    // --- Access control -------------------------------------------------------

    public function test_only_super_admin_financial_secretary_and_club_see_the_ledger(): void
    {
        $player = Player::factory()->create(['user_id' => $this->playerUser()->id]);
        Sanctum::actingAs($player->user);
        $this->getJson('/api/v1/payments')->assertForbidden();

        Sanctum::actingAs(Club::factory()->create()->user);
        $this->getJson('/api/v1/payments')->assertOk();

        Sanctum::actingAs($this->userWithRole(Role::FinancialSecretary));
        $this->getJson('/api/v1/payments')->assertOk();
    }

    public function test_a_club_only_sees_its_own_payments_on_the_ledger_even_if_it_asks_for_another_clubs(): void
    {
        $club = Club::factory()->create();
        $otherClub = Club::factory()->create();
        Payment::factory()->registration()->create(['payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id]);
        Payment::factory()->registration()->create(['payable_type' => Club::class, 'payable_id' => $otherClub->id, 'club_id' => $otherClub->id]);

        Sanctum::actingAs($club->user);

        $response = $this->getJson('/api/v1/payments?club_id='.$otherClub->id)->assertOk();
        $rows = $response->json('data');

        $this->assertCount(1, $rows);
        $this->assertSame($club->id, $rows[0]['club']['id'] ?? $rows[0]['club_id'] ?? null);
    }

    public function test_a_clubs_summary_only_counts_its_own_payments(): void
    {
        $club = Club::factory()->create();
        $otherClub = Club::factory()->create();
        Payment::factory()->registration()->create([
            'payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id,
            'status' => PaymentStatus::Completed->value, 'amount' => 6000000,
        ]);
        Payment::factory()->registration()->create([
            'payable_type' => Club::class, 'payable_id' => $otherClub->id, 'club_id' => $otherClub->id,
            'status' => PaymentStatus::Completed->value, 'amount' => 6000000,
        ]);

        Sanctum::actingAs($club->user);

        $this->getJson('/api/v1/payments/summary?club_id='.$otherClub->id)
            ->assertOk()
            ->assertJsonPath('data.total_revenue', 6000000);
    }

    // --- Search / date range / export (financial dashboard) -----------------

    public function test_the_ledger_can_be_searched_by_club_name_payer_name_or_reference(): void
    {
        $club = Club::factory()->create(['name' => 'Lagos Badminton Club']);
        $other = Club::factory()->create(['name' => 'Kano Smashers']);
        $mine = Payment::factory()->registration()->create([
            'payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id,
            'paystack_reference' => 'ABCIN-FINDME',
        ]);
        Payment::factory()->registration()->create([
            'payable_type' => Club::class, 'payable_id' => $other->id, 'club_id' => $other->id,
        ]);

        Sanctum::actingAs($this->userWithRole(Role::FinancialSecretary));

        $this->getJson('/api/v1/payments?search=Lagos')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
        $this->getJson('/api/v1/payments?search=FINDME')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
    }

    public function test_the_ledger_can_be_filtered_by_date_range(): void
    {
        $inRange = Payment::factory()->create(['created_at' => '2026-06-15']);
        Payment::factory()->create(['created_at' => '2026-01-01']);

        Sanctum::actingAs($this->userWithRole(Role::FinancialSecretary));

        $this->getJson('/api/v1/payments?date_from=2026-06-01&date_to=2026-06-30')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $inRange->id);
    }

    public function test_summary_breaks_down_revenue_by_type_and_includes_pending_amount(): void
    {
        Payment::factory()->registration()->create(['amount' => 6000000]); // completed, club_registration
        Payment::factory()->create(['type' => 'player_dues', 'amount' => 500000]); // completed
        Payment::factory()->pending()->create(['amount' => 300000]);

        Sanctum::actingAs($this->userWithRole(Role::FinancialSecretary));

        $summary = $this->getJson('/api/v1/payments/summary')->assertOk();

        $summary->assertJsonPath('data.revenue_by_type.club_registration', 6000000)
            ->assertJsonPath('data.revenue_by_type.player_dues', 500000)
            ->assertJsonPath('data.pending_amount', 300000);
        $this->assertCount(12, $summary->json('data.revenue_by_month'));
    }

    public function test_a_club_cannot_see_another_clubs_breakdown_even_when_it_asks_for_it(): void
    {
        $club = Club::factory()->create();
        $other = Club::factory()->create();
        Payment::factory()->registration()->create([
            'payable_type' => Club::class, 'payable_id' => $other->id, 'club_id' => $other->id,
            'status' => PaymentStatus::Completed->value, 'amount' => 6000000,
        ]);

        Sanctum::actingAs($club->user);

        $this->getJson('/api/v1/payments/summary?club_id='.$other->id)
            ->assertOk()->assertJsonPath('data.total_revenue', 0);
    }

    public function test_export_streams_a_csv_of_the_filtered_rows(): void
    {
        $club = Club::factory()->create(['name' => 'Lagos Badminton Club']);
        Payment::factory()->registration()->create([
            'payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id,
            'paystack_reference' => 'ABCIN-EXPORT1', 'amount' => 6000000,
        ]);

        Sanctum::actingAs($this->userWithRole(Role::FinancialSecretary));

        $response = $this->get('/api/v1/payments/export');

        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('ABCIN-EXPORT1', $csv);
        $this->assertStringContainsString('Lagos Badminton Club', $csv);
        $this->assertStringContainsString('60,000.00', $csv);
    }

    public function test_a_club_only_exports_its_own_payments_even_if_it_asks_for_another_clubs(): void
    {
        $club = Club::factory()->create();
        $other = Club::factory()->create(['name' => 'Kano Smashers']);
        Payment::factory()->registration()->create([
            'payable_type' => Club::class, 'payable_id' => $other->id, 'club_id' => $other->id,
        ]);

        Sanctum::actingAs($club->user);

        $csv = $this->get('/api/v1/payments/export?club_id='.$other->id)->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Kano Smashers', $csv);
    }

    public function test_a_payer_can_view_their_own_payment_but_not_someone_elses(): void
    {
        $club = Club::factory()->create();
        $payment = Payment::factory()->registration()->create(['payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id]);
        $otherClub = Club::factory()->create();

        Sanctum::actingAs($club->user);
        $this->getJson("/api/v1/payments/{$payment->id}")->assertOk();

        Sanctum::actingAs($otherClub->user);
        $this->getJson("/api/v1/payments/{$payment->id}")->assertForbidden();
    }

    public function test_only_the_payer_or_admin_roles_can_verify_a_payment(): void
    {
        $club = Club::factory()->create();
        $payment = Payment::factory()->pending()->registration()
            ->create(['payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id]);
        $otherClub = Club::factory()->create();

        $this->fakePaystackVerify('success', $payment->amount);

        Sanctum::actingAs($otherClub->user);
        $this->postJson("/api/v1/payments/{$payment->id}/verify")->assertForbidden();

        Sanctum::actingAs($club->user);
        $this->postJson("/api/v1/payments/{$payment->id}/verify")->assertOk();
    }

    // --- Club registration (fixed amount, approval gate) -----------------------

    public function test_the_callback_url_sent_to_paystack_carries_the_payment_id(): void
    {
        $club = Club::factory()->pending()->create();
        Sanctum::actingAs($club->user);

        $fake = Mockery::mock(PaystackClient::class);
        $fake->shouldReceive('initializeTransaction')
            ->once()
            ->withArgs(function (string $email, int $amount, string $reference, string $callbackUrl) {
                $payment = Payment::where('type', 'club_registration')->sole();

                return $callbackUrl === "http://localhost:4210/payments/callback?payment_id={$payment->id}";
            })
            ->andReturn(['authorization_url' => 'https://paystack.test/REF']);
        $this->app->instance(PaystackClient::class, $fake);

        $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'club_registration',
            'callback_url' => 'http://localhost:4210/payments/callback',
        ])->assertOk()->assertJsonStructure(['data' => ['payment_id']]);
    }

    public function test_club_registration_charges_the_fixed_configured_amount(): void
    {
        $club = Club::factory()->pending()->create();
        $this->fakePaystackInitialize();
        Sanctum::actingAs($club->user);

        $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'club_registration',
            'callback_url' => 'http://localhost:4210/payments/callback',
        ])->assertOk();

        $this->assertDatabaseHas('payments', [
            'payable_type' => Club::class,
            'payable_id' => $club->id,
            'type' => 'club_registration',
            'amount' => config('payments.club_registration_kobo'),
            'slot_key' => 'once',
        ]);
    }

    public function test_a_pending_club_can_be_approved_during_its_one_month_grace_period(): void
    {
        $club = Club::factory()->pending()->create(); // registered today — inside grace
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->postJson("/api/v1/clubs/{$club->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'active');
    }

    public function test_a_pending_club_cannot_be_approved_after_its_grace_period_without_paying(): void
    {
        $club = Club::factory()->pending()->create([
            'registration_date' => now()->subMonths(2)->toDateString(),
        ]);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->postJson("/api/v1/clubs/{$club->id}/approve")->assertStatus(400);

        Payment::factory()->registration()
            ->create(['payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id]);

        $this->postJson("/api/v1/clubs/{$club->id}/approve")->assertOk()->assertJsonPath('data.status', 'active');
    }

    public function test_reinstating_a_suspended_club_does_not_require_a_new_registration_payment(): void
    {
        $club = Club::factory()->create(); // active by default, already "paid" in spirit
        $club->update(['status' => ClubStatus::Suspended]);
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->postJson("/api/v1/clubs/{$club->id}/approve")->assertOk()->assertJsonPath('data.status', 'active');
    }

    // --- CR-9: an existing (roster-loaded) club never pays the ₦60,000 --------

    public function test_an_existing_club_never_owes_the_registration_fee_and_cannot_pay_it(): void
    {
        $club = Club::factory()->create(['is_existing' => true]);
        Sanctum::actingAs($club->user);

        $this->getJson("/api/v1/clubs/{$club->id}")->assertOk()->assertJsonPath('data.registration_fee_paid', true);

        $response = $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'club_registration',
            'callback_url' => 'http://localhost:4210/payments/callback',
        ]);

        $response->assertStatus(400)->assertJsonPath('message', 'Existing clubs pay the annual renewal only.');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_an_existing_club_gets_one_month_before_its_renewal_is_due(): void
    {
        $club = Club::factory()->create(['is_existing' => true]);
        Sanctum::actingAs($club->user);

        $this->getJson("/api/v1/clubs/{$club->id}")
            ->assertOk()
            ->assertJsonPath('data.renewal_due_at', now()->addMonthNoOverflow()->toDateString())
            ->assertJsonPath('data.fee_grace_active', true)
            ->assertJsonPath('data.standing_reason', null);

        $this->travel(2)->months();

        $this->getJson("/api/v1/clubs/{$club->id}")
            ->assertOk()
            ->assertJsonPath('data.fee_grace_active', false)
            ->assertJsonPath('data.standing_reason', 'renewal_overdue');
    }

    public function test_a_new_self_registered_club_pays_60000_then_50000_the_following_year(): void
    {
        $club = Club::factory()->create(['is_existing' => false]);
        Sanctum::actingAs($club->user);

        $this->fakePaystackInitialize(times: 2);

        $registration = $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'club_registration',
            'callback_url' => 'http://localhost:4210/payments/callback',
        ])->assertOk();
        $this->assertDatabaseHas('payments', ['type' => 'club_registration', 'amount' => 6000000]);

        $payment = Payment::where('club_id', $club->id)->where('type', 'club_registration')->first();
        $payment->update(['status' => 'completed', 'completed_at' => now()]);

        // A full year of good standing follows the registration — not due again immediately.
        $this->assertNotSame('renewal_overdue', app(PaymentService::class)->standingReason($club->fresh()));

        $renewal = $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'club_renewal',
            'callback_url' => 'http://localhost:4210/payments/callback',
        ])->assertOk();
        $this->assertDatabaseHas('payments', ['type' => 'club_renewal', 'amount' => 5000000]);
    }

    // --- CR-8: an overdue club is read-only everywhere except paying ----------

    public function test_a_new_club_can_operate_during_its_one_month_grace_period(): void
    {
        $club = Club::factory()->create(); // not is_existing, no registration payment, registered today
        Sanctum::actingAs($club->user);

        $this->getJson("/api/v1/clubs/{$club->id}")
            ->assertOk()
            ->assertJsonPath('data.in_good_standing', true)
            ->assertJsonPath('data.fee_grace_active', true)
            ->assertJsonPath('data.standing_reason', null);

        $this->patchJson("/api/v1/clubs/{$club->id}", ['address' => 'New address'])->assertOk();
    }

    public function test_a_club_with_an_unpaid_registration_cannot_edit_its_own_profile_once_grace_ends(): void
    {
        $club = Club::factory()->create([
            'registration_date' => now()->subMonths(2)->toDateString(),
        ]); // not is_existing, no registration payment, grace window over
        Sanctum::actingAs($club->user);

        $this->getJson("/api/v1/clubs/{$club->id}")
            ->assertOk()
            ->assertJsonPath('data.in_good_standing', false)
            ->assertJsonPath('data.standing_reason', 'registration_unpaid');

        $this->patchJson("/api/v1/clubs/{$club->id}", ['address' => 'New address'])->assertForbidden();
    }

    public function test_a_club_with_an_overdue_renewal_cannot_edit_its_own_profile_either(): void
    {
        $club = Club::factory()->create([
            'is_existing' => true,
            'registration_date' => now()->subMonths(2)->toDateString(),
        ]); // registration "paid", but grace window and renewal are over

        $this->assertSame('renewal_overdue', app(PaymentService::class)->standingReason($club));

        Sanctum::actingAs($club->user);
        $this->patchJson("/api/v1/clubs/{$club->id}", ['address' => 'New address'])->assertForbidden();
    }

    public function test_an_overdue_club_can_still_view_its_data_and_pay(): void
    {
        $club = Club::factory()->create([
            'is_existing' => true,
            'registration_date' => now()->subMonths(2)->toDateString(),
        ]);
        $this->fakePaystackInitialize();
        Sanctum::actingAs($club->user);

        $this->getJson("/api/v1/clubs/{$club->id}")->assertOk();

        $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'club_renewal',
            'callback_url' => 'http://localhost:4210/payments/callback',
        ])->assertOk();
    }

    // --- Club renewal (fixed amount) -------------------------------------------

    public function test_club_renewal_charges_the_fixed_configured_amount(): void
    {
        $club = Club::factory()->create();
        $this->fakePaystackInitialize();
        Sanctum::actingAs($club->user);

        $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'club_renewal',
            'callback_url' => 'http://localhost:4210/payments/callback',
        ])->assertOk();

        $this->assertDatabaseHas('payments', [
            'payable_type' => Club::class,
            'payable_id' => $club->id,
            'type' => 'club_renewal',
            'amount' => config('payments.club_renewal_kobo'),
            'slot_key' => now()->format('Y'),
        ]);
    }

    // --- Player dues (per-club amount, cadence) --------------------------------

    public function test_player_dues_amount_comes_from_the_club_not_a_global_constant(): void
    {
        $club = Club::factory()->create(['dues_amount_kobo' => 750000]);
        $player = Player::factory()->create(['user_id' => $this->playerUser()->id]);
        Membership::factory()->for($player)->for($club)->create(['status' => MembershipStatus::Approved]);
        $this->fakePaystackInitialize();
        Sanctum::actingAs($player->user);

        $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'player_dues', 'club_id' => $club->id, 'callback_url' => 'http://localhost:4210/payments/callback',
        ])->assertOk();

        $this->assertDatabaseHas('payments', ['payable_type' => Player::class, 'payable_id' => $player->id, 'amount' => 750000]);
    }

    public function test_a_club_with_dues_off_rejects_a_player_dues_payment(): void
    {
        $club = Club::factory()->create(['dues_amount_kobo' => null]);
        $player = Player::factory()->create(['user_id' => $this->playerUser()->id]);
        Membership::factory()->for($player)->for($club)->create(['status' => MembershipStatus::Approved]);
        Sanctum::actingAs($player->user);

        $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'player_dues', 'club_id' => $club->id, 'callback_url' => 'http://localhost:4210/payments/callback',
        ])
            ->assertStatus(400)
            ->assertJsonPath('message', 'This club has not set a due amount — nothing to pay.');
    }

    public function test_a_player_not_an_approved_member_of_the_club_cannot_pay_its_dues(): void
    {
        $club = Club::factory()->create(['dues_amount_kobo' => 500000]);
        $player = Player::factory()->create(['user_id' => $this->playerUser()->id]);
        Sanctum::actingAs($player->user);

        $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'player_dues', 'club_id' => $club->id, 'callback_url' => 'http://localhost:4210/payments/callback',
        ])
            ->assertStatus(400)
            ->assertJsonPath('message', 'You are not an approved member of this club.');
    }

    public function test_a_dual_club_player_pays_each_club_separately(): void
    {
        $primary = Club::factory()->create(['dues_amount_kobo' => 500000]);
        $secondary = Club::factory()->create(['dues_amount_kobo' => 300000]);
        $player = Player::factory()->create(['user_id' => $this->playerUser()->id]);
        Membership::factory()->for($player)->for($primary)->create(['type' => MembershipType::Primary, 'status' => MembershipStatus::Approved]);
        Membership::factory()->for($player)->for($secondary)->create(['type' => MembershipType::Secondary, 'status' => MembershipStatus::Approved]);
        Sanctum::actingAs($player->user);

        $this->fakePaystackInitialize(times: 2);
        $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'player_dues', 'club_id' => $primary->id, 'callback_url' => 'http://localhost:4210/payments/callback',
        ])->assertOk();

        $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'player_dues', 'club_id' => $secondary->id, 'callback_url' => 'http://localhost:4210/payments/callback',
        ])->assertOk();

        $this->assertSame(2, Payment::where('payable_type', Player::class)->where('payable_id', $player->id)->count());
        $this->assertDatabaseHas('payments', ['club_id' => $primary->id, 'amount' => 500000]);
        $this->assertDatabaseHas('payments', ['club_id' => $secondary->id, 'amount' => 300000]);
    }

    public function test_monthly_cadence_uses_a_year_month_slot_instead_of_a_year(): void
    {
        $club = Club::factory()->create(['dues_amount_kobo' => 200000, 'dues_cadence' => 'monthly']);
        $player = Player::factory()->create(['user_id' => $this->playerUser()->id]);
        Membership::factory()->for($player)->for($club)->create(['status' => MembershipStatus::Approved]);
        $this->fakePaystackInitialize();
        Sanctum::actingAs($player->user);

        $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'player_dues', 'club_id' => $club->id, 'callback_url' => 'http://localhost:4210/payments/callback',
        ])->assertOk();

        $this->assertDatabaseHas('payments', ['club_id' => $club->id, 'slot_key' => now()->format('Y-m')]);
    }

    public function test_quarterly_cadence_blocks_a_second_payment_in_the_same_quarter_but_allows_the_next(): void
    {
        $club = Club::factory()->create(['dues_amount_kobo' => 150000, 'dues_cadence' => 'quarterly']);
        $player = Player::factory()->create(['user_id' => $this->playerUser()->id]);
        Membership::factory()->for($player)->for($club)->create(['status' => MembershipStatus::Approved]);
        Sanctum::actingAs($player->user);

        $this->fakePaystackInitialize();
        $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'player_dues', 'club_id' => $club->id, 'callback_url' => 'http://localhost:4210/payments/callback',
        ])->assertOk();

        $expectedSlot = now()->format('Y').'-Q'.now()->quarter;
        $this->assertDatabaseHas('payments', ['club_id' => $club->id, 'slot_key' => $expectedSlot]);

        // Complete it, then the same quarter refuses a second payment —
        // same slot_key defence as every other cadence.
        Payment::where('club_id', $club->id)->update(['status' => 'completed', 'completed_at' => now()]);

        $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'player_dues', 'club_id' => $club->id, 'callback_url' => 'http://localhost:4210/payments/callback',
        ])->assertStatus(400)->assertJsonPath('message', 'This has already been paid.');

        $this->assertSame(1, Payment::where('club_id', $club->id)->count());
    }

    // --- No double payments: the slot_key defence -------------------------------

    public function test_a_second_initialize_for_the_same_slot_reuses_the_pending_row(): void
    {
        $club = Club::factory()->create();
        Sanctum::actingAs($club->user);

        $this->fakePaystackInitialize(times: 2);
        $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'club_renewal', 'callback_url' => 'http://localhost:4210/payments/callback',
        ])->assertOk();

        $this->assertSame(1, Payment::where('type', 'club_renewal')->count());
        $first = Payment::where('type', 'club_renewal')->sole();
        $firstReference = $first->paystack_reference;

        $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'club_renewal', 'callback_url' => 'http://localhost:4210/payments/callback',
        ])->assertOk();

        // Still exactly one row — the retry updated it in place with a fresh reference
        // (Paystack rejects a reference it has already seen, even unpaid).
        $this->assertSame(1, Payment::where('type', 'club_renewal')->count());
        $second = Payment::where('type', 'club_renewal')->sole();
        $this->assertSame($first->id, $second->id);
        $this->assertNotSame($firstReference, $second->paystack_reference);
    }

    public function test_a_completed_slot_refuses_a_new_payment(): void
    {
        $club = Club::factory()->create();
        Payment::factory()->registration()
            ->create(['payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id, 'slot_key' => 'once']);
        Sanctum::actingAs($club->user);

        $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'club_registration', 'callback_url' => 'http://localhost:4210/payments/callback',
        ])
            ->assertStatus(400)
            ->assertJsonPath('message', 'This has already been paid.');
    }

    public function test_a_failed_payment_frees_its_slot_for_a_genuine_retry(): void
    {
        $club = Club::factory()->create();
        $failed = Payment::factory()->failed()->registration()
            ->create(['payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id, 'slot_key' => null]);
        Sanctum::actingAs($club->user);

        $this->fakePaystackInitialize('RETRY-REF');
        $this->postJson('/api/v1/payments/paystack/initialize', [
            'type' => 'club_registration', 'callback_url' => 'http://localhost:4210/payments/callback',
        ])->assertOk();

        // A brand new row, distinct from the abandoned failed one.
        $this->assertSame(2, Payment::where('type', 'club_registration')->count());
        $this->assertDatabaseHas('payments', ['id' => $failed->id, 'status' => 'failed', 'slot_key' => null]);
    }

    // --- Webhook: signature + idempotency ---------------------------------------

    public function test_webhook_rejects_an_invalid_signature(): void
    {
        $this->postJson('/api/v1/payments/paystack/webhook', ['event' => 'charge.success', 'data' => ['reference' => 'x']])
            ->assertStatus(400);
    }

    public function test_webhook_completes_a_payment_only_after_server_side_verification(): void
    {
        $club = Club::factory()->create();
        $payment = Payment::factory()->pending()->registration()
            ->create(['payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id, 'paystack_reference' => 'WEBHOOK-REF']);

        $this->fakePaystackVerify('success', $payment->amount);
        $this->postSignedWebhook('WEBHOOK-REF')->assertOk();

        $fresh = $payment->fresh();
        $this->assertSame('completed', $fresh->status->value);
        $this->assertNotNull($fresh->completed_at);
        $this->assertNotNull($fresh->certificate_path);
    }

    public function test_webhook_marks_a_payment_failed_when_paystack_disagrees(): void
    {
        $club = Club::factory()->create();
        $payment = Payment::factory()->pending()->registration()
            ->create(['payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id, 'paystack_reference' => 'BAD-REF', 'slot_key' => 'once']);

        $this->fakePaystackVerify('abandoned', $payment->amount);
        $this->postSignedWebhook('BAD-REF')->assertOk();

        $fresh = $payment->fresh();
        $this->assertSame('failed', $fresh->status->value);
        $this->assertNull($fresh->slot_key); // slot freed for a retry
    }

    public function test_a_transient_paystack_status_leaves_the_payment_pending_for_a_later_retry(): void
    {
        $club = Club::factory()->create();
        $payment = Payment::factory()->pending()->registration()
            ->create(['payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id, 'paystack_reference' => 'PROCESSING-REF']);

        $this->fakePaystackVerify('processing', $payment->amount);
        Sanctum::actingAs($club->user);

        $this->postJson("/api/v1/payments/{$payment->id}/verify")
            ->assertOk()->assertJsonPath('data.status', 'pending');

        $this->assertSame('pending', $payment->fresh()->status->value);
    }

    public function test_a_wrongly_failed_payment_is_resurrected_to_completed_once_paystack_confirms_success(): void
    {
        $club = Club::factory()->create();
        $payment = Payment::factory()->failed()->registration()
            ->create(['payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id, 'paystack_reference' => 'RESURRECT-REF']);

        $this->fakePaystackVerify('success', $payment->amount);
        Sanctum::actingAs($club->user);

        $this->postJson("/api/v1/payments/{$payment->id}/verify")
            ->assertOk()->assertJsonPath('data.status', 'completed');

        $this->assertSame('completed', $payment->fresh()->status->value);
    }

    public function test_webhook_is_idempotent_for_an_already_completed_payment(): void
    {
        $club = Club::factory()->create();
        Payment::factory()->registration()
            ->create(['payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id, 'paystack_reference' => 'DONE-REF']);

        $fake = Mockery::mock(PaystackClient::class);
        $fake->shouldNotReceive('verifyTransaction');
        $this->app->instance(PaystackClient::class, $fake);

        $this->postSignedWebhook('DONE-REF')->assertOk();
    }

    // --- Manual verify (the callback-page trigger) -------------------------------

    public function test_verify_completes_a_pending_payment_the_same_way_the_webhook_does(): void
    {
        $club = Club::factory()->create();
        $payment = Payment::factory()->pending()->registration()
            ->create(['payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id, 'paystack_reference' => 'VERIFY-REF']);

        $this->fakePaystackVerify('success', $payment->amount);
        Sanctum::actingAs($club->user);

        $this->postJson("/api/v1/payments/{$payment->id}/verify")
            ->assertOk()->assertJsonPath('data.status', 'completed');
    }

    public function test_verify_is_idempotent_and_never_re_calls_paystack_once_completed(): void
    {
        $club = Club::factory()->create();
        $payment = Payment::factory()->registration()
            ->create(['payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id]);

        $fake = Mockery::mock(PaystackClient::class);
        $fake->shouldNotReceive('verifyTransaction');
        $this->app->instance(PaystackClient::class, $fake);
        Sanctum::actingAs($club->user);

        $this->postJson("/api/v1/payments/{$payment->id}/verify")
            ->assertOk()->assertJsonPath('data.status', 'completed');
    }

    // --- Certificate --------------------------------------------------------

    public function test_a_completed_registration_produces_a_viewable_and_downloadable_certificate(): void
    {
        $club = Club::factory()->create();
        $payment = Payment::factory()->pending()->registration()
            ->create(['payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id, 'paystack_reference' => 'CERT-REF']);

        $this->fakePaystackVerify('success', $payment->amount);
        $this->postSignedWebhook('CERT-REF')->assertOk();

        Sanctum::actingAs($club->user);
        $this->getJson("/api/v1/payments/{$payment->id}/certificate/base64")
            ->assertOk()
            ->assertJson(fn ($json) => $json->where('success', true)
                ->where('data', fn ($d) => str_starts_with($d, 'data:application/pdf;base64,'))->etc());
    }

    public function test_the_certificate_file_streams_as_a_real_pdf_not_a_base64_json_blob(): void
    {
        $club = Club::factory()->create();
        $payment = Payment::factory()->pending()->registration()
            ->create(['payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id, 'paystack_reference' => 'STREAM-REF']);

        $this->fakePaystackVerify('success', $payment->amount);
        $this->postSignedWebhook('STREAM-REF')->assertOk();

        Sanctum::actingAs($club->user);
        $response = $this->get("/api/v1/payments/{$payment->id}/certificate");

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_no_certificate_before_the_payment_completes(): void
    {
        $club = Club::factory()->create();
        $payment = Payment::factory()->pending()->registration()
            ->create(['payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id]);

        Sanctum::actingAs($club->user);
        $this->getJson("/api/v1/payments/{$payment->id}/certificate/base64")->assertNotFound();
        $this->getJson("/api/v1/payments/{$payment->id}/certificate")->assertNotFound();
    }

    // --- Summary -----------------------------------------------------------------

    public function test_summary_figures_only_count_completed_or_pending_as_appropriate(): void
    {
        Payment::factory()->create(['amount' => 100000]); // completed
        Payment::factory()->create(['amount' => 200000]); // completed
        Payment::factory()->pending()->create(['amount' => 300000]);
        Payment::factory()->failed()->create(['amount' => 999999]);

        Sanctum::actingAs($this->userWithRole(Role::FinancialSecretary));
        $summary = $this->getJson('/api/v1/payments/summary')->assertOk();

        $this->assertSame(300000, $summary->json('data.total_revenue'));
        $this->assertSame(1, $summary->json('data.pending_payments'));
    }

    // --- Helpers --------------------------------------------------------------

    /**
     * Laravel's Route caches the controller it resolves (and everything
     * constructor-injected into it, including PaymentService) on the Route
     * object itself, for the lifetime of the test — not just the request.
     * So within one test, every call to the SAME route reuses the SAME
     * PaymentService → PaystackClient, however many times `app()->instance()`
     * is called after the first request. Call this once per test with the
     * total number of initialize calls you expect across the whole test.
     */
    private function fakePaystackInitialize(string $reference = 'REF', int $times = 1): void
    {
        $fake = Mockery::mock(PaystackClient::class);
        $fake->shouldReceive('initializeTransaction')->times($times)
            ->andReturn(['authorization_url' => "https://paystack.test/{$reference}"]);
        $this->app->instance(PaystackClient::class, $fake);
    }

    private function fakePaystackVerify(string $status, int $amount): void
    {
        $fake = Mockery::mock(PaystackClient::class);
        $fake->shouldReceive('verifyTransaction')->once()
            ->andReturn(['status' => $status, 'amount' => $amount]);
        $this->app->instance(PaystackClient::class, $fake);
    }

    private function postSignedWebhook(string $reference): TestResponse
    {
        $payload = ['event' => 'charge.success', 'data' => ['reference' => $reference]];
        $secret = config('services.paystack.secret_key') ?: 'test-secret';
        config(['services.paystack.secret_key' => $secret]);
        $signature = hash_hmac('sha512', json_encode($payload), $secret);

        return $this->postJson('/api/v1/payments/paystack/webhook', $payload, ['x-paystack-signature' => $signature]);
    }

    private function userWithRole(Role $role): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole($role->value);
    }

    private function playerUser(): User
    {
        return $this->userWithRole(Role::Player);
    }
}

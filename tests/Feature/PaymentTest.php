<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClubStatus;
use App\Enums\MembershipStatus;
use App\Enums\MembershipType;
use App\Enums\Role;
use App\Models\Club;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Player;
use App\Models\User;
use App\Services\Paystack\PaystackClient;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_only_super_admin_and_financial_secretary_see_the_ledger(): void
    {
        Sanctum::actingAs(Club::factory()->create()->user);
        $this->getJson('/api/v1/payments')->assertForbidden();

        Sanctum::actingAs($this->userWithRole(Role::FinancialSecretary));
        $this->getJson('/api/v1/payments')->assertOk();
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

    public function test_only_super_admin_and_financial_secretary_can_confirm_a_transfer(): void
    {
        $club = Club::factory()->create();
        $payment = Payment::factory()->pending()->bankTransfer()->registration()
            ->create(['payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id]);

        Sanctum::actingAs($club->user);
        $this->patchJson("/api/v1/payments/{$payment->id}/confirm")->assertForbidden();

        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));
        $this->patchJson("/api/v1/payments/{$payment->id}/confirm")->assertOk();
    }

    // --- Club registration (fixed amount, approval gate) -----------------------

    public function test_club_registration_charges_the_fixed_configured_amount(): void
    {
        $club = Club::factory()->pending()->create();
        $this->fakePaystackInitialize('REG-REF');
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
        ]);
    }

    public function test_a_pending_club_cannot_be_approved_before_its_registration_fee_is_paid(): void
    {
        $club = Club::factory()->pending()->create();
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

    // --- Club renewal (fixed amount) -------------------------------------------

    public function test_club_renewal_charges_the_fixed_configured_amount_via_bank_transfer(): void
    {
        $club = Club::factory()->create();
        Sanctum::actingAs($club->user);

        $this->postJson('/api/v1/payments', ['type' => 'club_renewal'])
            ->assertCreated()
            ->assertJsonPath('data.amount', config('payments.club_renewal_kobo'))
            ->assertJsonPath('data.status', 'pending');
    }

    // --- Player dues (per-club amount) -----------------------------------------

    public function test_player_dues_amount_comes_from_the_club_not_a_global_constant(): void
    {
        $club = Club::factory()->create(['monthly_dues_kobo' => 750000]);
        $player = Player::factory()->create(['user_id' => $this->playerUser()->id]);
        Membership::factory()->for($player)->for($club)->create(['status' => MembershipStatus::Approved]);
        Sanctum::actingAs($player->user);

        $this->postJson('/api/v1/payments', ['type' => 'player_dues', 'club_id' => $club->id])
            ->assertCreated()
            ->assertJsonPath('data.amount', 750000);
    }

    public function test_a_club_with_dues_off_rejects_a_player_dues_payment(): void
    {
        $club = Club::factory()->create(['monthly_dues_kobo' => null]);
        $player = Player::factory()->create(['user_id' => $this->playerUser()->id]);
        Membership::factory()->for($player)->for($club)->create(['status' => MembershipStatus::Approved]);
        Sanctum::actingAs($player->user);

        $this->postJson('/api/v1/payments', ['type' => 'player_dues', 'club_id' => $club->id])
            ->assertStatus(400)
            ->assertJsonPath('message', 'This club has not set a monthly due — nothing to pay.');
    }

    public function test_a_player_not_an_approved_member_of_the_club_cannot_pay_its_dues(): void
    {
        $club = Club::factory()->create(['monthly_dues_kobo' => 500000]);
        $player = Player::factory()->create(['user_id' => $this->playerUser()->id]);
        Sanctum::actingAs($player->user);

        $this->postJson('/api/v1/payments', ['type' => 'player_dues', 'club_id' => $club->id])
            ->assertStatus(400)
            ->assertJsonPath('message', 'You are not an approved member of this club.');
    }

    public function test_a_dual_club_player_pays_each_club_separately(): void
    {
        $primary = Club::factory()->create(['monthly_dues_kobo' => 500000]);
        $secondary = Club::factory()->create(['monthly_dues_kobo' => 300000]);
        $player = Player::factory()->create(['user_id' => $this->playerUser()->id]);
        Membership::factory()->for($player)->for($primary)->create(['type' => MembershipType::Primary, 'status' => MembershipStatus::Approved]);
        Membership::factory()->for($player)->for($secondary)->create(['type' => MembershipType::Secondary, 'status' => MembershipStatus::Approved]);
        Sanctum::actingAs($player->user);

        $this->postJson('/api/v1/payments', ['type' => 'player_dues', 'club_id' => $primary->id])
            ->assertCreated()->assertJsonPath('data.amount', 500000);
        $this->postJson('/api/v1/payments', ['type' => 'player_dues', 'club_id' => $secondary->id])
            ->assertCreated()->assertJsonPath('data.amount', 300000);

        $this->assertSame(2, Payment::where('payable_type', Player::class)->where('payable_id', $player->id)->count());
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

        $fake = Mockery::mock(PaystackClient::class);
        $fake->shouldReceive('verifyTransaction')->once()->with('WEBHOOK-REF')
            ->andReturn(['status' => 'success', 'amount' => $payment->amount]);
        $this->app->instance(PaystackClient::class, $fake);

        $payload = ['event' => 'charge.success', 'data' => ['reference' => 'WEBHOOK-REF']];
        $secret = config('services.paystack.secret_key') ?: 'test-secret';
        config(['services.paystack.secret_key' => $secret]);
        $signature = hash_hmac('sha512', json_encode($payload), $secret);

        $this->postJson('/api/v1/payments/paystack/webhook', $payload, ['x-paystack-signature' => $signature])
            ->assertOk();

        $this->assertSame('completed', $payment->fresh()->status->value);
    }

    public function test_webhook_is_idempotent_for_an_already_completed_payment(): void
    {
        $club = Club::factory()->create();
        $payment = Payment::factory()->registration()
            ->create(['payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id, 'paystack_reference' => 'DONE-REF']);

        $fake = Mockery::mock(PaystackClient::class);
        $fake->shouldNotReceive('verifyTransaction');
        $this->app->instance(PaystackClient::class, $fake);

        $payload = ['event' => 'charge.success', 'data' => ['reference' => 'DONE-REF']];
        $secret = config('services.paystack.secret_key') ?: 'test-secret';
        config(['services.paystack.secret_key' => $secret]);
        $signature = hash_hmac('sha512', json_encode($payload), $secret);

        $this->postJson('/api/v1/payments/paystack/webhook', $payload, ['x-paystack-signature' => $signature])
            ->assertOk();
    }

    // --- Bank transfer confirmation ---------------------------------------------

    public function test_a_bank_transfer_stays_pending_until_confirmed(): void
    {
        $club = Club::factory()->create();
        Sanctum::actingAs($club->user);
        $created = $this->postJson('/api/v1/payments', ['type' => 'club_renewal'])->assertCreated();
        $paymentId = $created->json('data.id');

        $this->assertDatabaseHas('payments', ['id' => $paymentId, 'status' => 'pending']);

        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));
        $this->patchJson("/api/v1/payments/{$paymentId}/confirm")->assertOk()->assertJsonPath('data.status', 'completed');
    }

    public function test_confirming_an_already_completed_payment_is_rejected(): void
    {
        $payment = Payment::factory()->create(); // Completed by default
        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->patchJson("/api/v1/payments/{$payment->id}/confirm")
            ->assertStatus(400)
            ->assertJsonPath('message', 'Only a pending bank transfer can be confirmed.');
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

    private function fakePaystackInitialize(string $reference): void
    {
        $fake = Mockery::mock(PaystackClient::class);
        $fake->shouldReceive('initializeTransaction')->once()
            ->andReturn(['authorization_url' => "https://paystack.test/{$reference}"]);
        $this->app->instance(PaystackClient::class, $fake);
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

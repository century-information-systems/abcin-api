<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Otp;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_a_player_can_register_and_is_pending_until_otp_verified(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Amina Yusuf',
            'email' => 'amina@example.com',
            'phone' => '+2348012345678',
            'password' => 'password1',
            'password_confirmation' => 'password1',
            'type' => 'player',
            'nin' => '12345678901',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.role', 'player');

        $this->assertDatabaseHas('users', ['email' => 'amina@example.com', 'status' => 'pending']);
        $this->assertDatabaseCount('otps', 1);
    }

    public function test_registering_with_no_email_activates_immediately_and_sends_no_otp(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Bashir Lawal',
            'phone' => '+2348099998888',
            'password' => 'password1',
            'password_confirmation' => 'password1',
            'type' => 'player',
            'nin' => '10987654321',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('message', 'Registered. You can log in now.');

        $this->assertDatabaseHas('users', ['phone' => '+2348099998888', 'email' => null, 'status' => 'active']);
        $this->assertDatabaseCount('otps', 0);
        Mail::assertNothingQueued();

        $login = $this->postJson('/api/v1/auth/login', [
            'identifier' => '+2348099998888',
            'password' => 'password1',
        ]);

        $login->assertStatus(200)->assertJsonStructure(['data' => ['token', 'user']]);
    }

    public function test_an_email_registered_user_can_also_log_in_with_their_phone(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registrationPayload());
        $user = User::where('email', 'amina@example.com')->firstOrFail();
        $otp = Otp::where('user_id', $user->id)->latest()->firstOrFail();
        $this->postJson('/api/v1/auth/otp/verify', ['user_id' => $user->id, 'code' => $otp->code]);

        $login = $this->postJson('/api/v1/auth/login', [
            'identifier' => '+2348012345678',
            'password' => 'password1',
        ]);

        $login->assertStatus(200)->assertJsonStructure(['data' => ['token', 'user']]);
    }

    public function test_login_by_phone_matches_regardless_of_local_or_234_form(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registrationPayload());
        $user = User::where('email', 'amina@example.com')->firstOrFail();
        $otp = Otp::where('user_id', $user->id)->latest()->firstOrFail();
        $this->postJson('/api/v1/auth/otp/verify', ['user_id' => $user->id, 'code' => $otp->code]);

        // Stored normalized as +2348012345678 (see registrationPayload); typing
        // the local 0-prefixed form at login must still find the same account.
        $login = $this->postJson('/api/v1/auth/login', [
            'identifier' => '08012345678',
            'password' => 'password1',
        ]);

        $login->assertStatus(200)->assertJsonStructure(['data' => ['token', 'user']]);
    }

    public function test_resending_an_otp_for_a_no_email_account_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Bashir Lawal',
            'phone' => '+2348099998888',
            'password' => 'password1',
            'password_confirmation' => 'password1',
            'type' => 'player',
            'nin' => '10987654321',
        ]);
        $user = User::where('phone', '+2348099998888')->firstOrFail();

        $response = $this->postJson('/api/v1/auth/otp/resend', ['user_id' => $user->id]);

        $response->assertStatus(400)
            ->assertJsonPath('message', 'This account has no email on file — there is no code to resend.');
    }

    public function test_login_is_rejected_before_otp_verification(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registrationPayload());

        $response = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'amina@example.com',
            'password' => 'password1',
        ]);

        $response->assertStatus(400)->assertJsonPath('success', false);
    }

    public function test_verifying_the_otp_activates_the_account_and_allows_login(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registrationPayload());

        $user = User::where('email', 'amina@example.com')->firstOrFail();
        $otp = Otp::where('user_id', $user->id)->latest()->firstOrFail();

        $verify = $this->postJson('/api/v1/auth/otp/verify', [
            'user_id' => $user->id,
            'code' => $otp->code,
        ]);

        $verify->assertStatus(200)->assertJsonPath('data.verified', true);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'status' => 'active']);

        $login = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'amina@example.com',
            'password' => 'password1',
        ]);

        $login->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['token', 'user']]);
    }

    public function test_an_expired_or_wrong_otp_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registrationPayload());

        $user = User::where('email', 'amina@example.com')->firstOrFail();

        $response = $this->postJson('/api/v1/auth/otp/verify', [
            'user_id' => $user->id,
            'code' => '000000',
        ]);

        $response->assertStatus(400)->assertJsonPath('success', false);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'status' => 'pending']);
    }

    public function test_me_returns_the_authenticated_users_role(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registrationPayload());
        $user = User::where('email', 'amina@example.com')->firstOrFail();
        $otp = Otp::where('user_id', $user->id)->latest()->firstOrFail();
        $this->postJson('/api/v1/auth/otp/verify', ['user_id' => $user->id, 'code' => $otp->code]);

        $login = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'amina@example.com',
            'password' => 'password1',
        ]);
        $token = $login->json('data.token');

        $me = $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/auth/me');

        $me->assertStatus(200)->assertJsonPath('data.role', 'player');
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registrationPayload());
        $user = User::where('email', 'amina@example.com')->firstOrFail();
        $otp = Otp::where('user_id', $user->id)->latest()->firstOrFail();
        $this->postJson('/api/v1/auth/otp/verify', ['user_id' => $user->id, 'code' => $otp->code]);

        $login = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'amina@example.com',
            'password' => 'password1',
        ]);
        $token = $login->json('data.token');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/logout')
            ->assertStatus(200);

        // The token row itself is gone — the real-world proof that logout
        // revokes it. We don't re-request /me with the same (now-deleted)
        // token here: Laravel's test client reuses one Application/guard
        // instance across calls in a single test method, and Sanctum's
        // RequestGuard caches its resolved user for that instance's
        // lifetime — so a same-test re-request can still "succeed" on a
        // token that's actually gone from the DB. A real second HTTP
        // request (a fresh process, as in production) re-resolves the
        // guard from scratch and would correctly 401.
        $tokenId = explode('|', $token)[0];
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenId]);
    }

    public function test_forgot_password_always_returns_a_generic_success_message(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registrationPayload());

        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'amina@example.com']);
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com']);

        // Same generic response either way — never reveal whether the email exists.
        $known->assertStatus(200)->assertJsonPath('success', true);
        $unknown->assertStatus(200)->assertJsonPath('success', true);
    }

    public function test_reset_password_with_a_valid_token_updates_the_password(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registrationPayload());
        $user = User::where('email', 'amina@example.com')->firstOrFail();

        $token = Password::createToken($user);

        $response = $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'amina@example.com',
            'token' => $token,
            'password' => 'newpassword1',
            'password_confirmation' => 'newpassword1',
        ]);

        $response->assertStatus(200)->assertJsonPath('success', true);
        $this->assertTrue(Hash::check('newpassword1', $user->fresh()->password));
    }

    public function test_reset_password_with_an_invalid_token_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registrationPayload());

        $response = $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'amina@example.com',
            'token' => 'not-a-real-token',
            'password' => 'newpassword1',
            'password_confirmation' => 'newpassword1',
        ]);

        $response->assertStatus(400)->assertJsonPath('success', false);
    }

    public function test_an_authenticated_user_can_change_their_own_password(): void
    {
        $user = User::factory()->create(['status' => 'active', 'password' => Hash::make('oldpassword1')]);
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/auth/password', [
            'current_password' => 'oldpassword1',
            'password' => 'newpassword1',
            'password_confirmation' => 'newpassword1',
        ])->assertOk()->assertJsonPath('success', true);

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('newpassword1', $fresh->password));
        $this->assertFalse($fresh->must_change_password);
    }

    public function test_changing_password_with_the_wrong_current_password_is_rejected(): void
    {
        $user = User::factory()->create(['status' => 'active', 'password' => Hash::make('oldpassword1')]);
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/auth/password', [
            'current_password' => 'wrong-password',
            'password' => 'newpassword1',
            'password_confirmation' => 'newpassword1',
        ])->assertStatus(400)->assertJsonPath('success', false);

        $this->assertTrue(Hash::check('oldpassword1', $user->fresh()->password));
    }

    /**
     * @return array<string, string>
     */
    private function registrationPayload(): array
    {
        return [
            'name' => 'Amina Yusuf',
            'email' => 'amina@example.com',
            'phone' => '+2348012345678',
            'password' => 'password1',
            'password_confirmation' => 'password1',
            'type' => 'player',
            'nin' => '12345678901',
        ];
    }
}

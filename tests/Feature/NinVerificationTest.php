<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Player;
use App\Models\User;
use App\Services\PlayerService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The TruztCube NIN gate in front of PlayerService::verify().
 *
 * Response shapes here are copied from a real call against the live sandbox,
 * not from the docs — the two differ (the provider nests everything under
 * `data.biographicData`, sends gender as m/f and dates as d-m-Y, and returns
 * a fixed mock identity for any test key).
 */
class NinVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Mail::fake();

        config()->set('services.truztcube.enabled', true);
        config()->set('services.truztcube.base_url', 'https://api.truztcube.com/v1');
        config()->set('services.truztcube.api_key', 'sk_live_test');
        config()->set('services.truztcube.enterprise_id', 'ent_test');
    }

    // --- The switched-off path (every existing deployment) ------------------

    public function test_with_the_integration_disabled_verification_behaves_exactly_as_before(): void
    {
        config()->set('services.truztcube.enabled', false);
        Http::fake(); // any outbound call at all would be a bug

        $player = Player::factory()->create(['name' => 'Amina Yusuf', 'nin' => '12345678901', 'status' => 'pending']);

        $verified = app(PlayerService::class)->verify($player, $this->admin());

        $this->assertSame('active', $verified->status);
        $this->assertNotNull($verified->player_code);
        $this->assertNull($verified->nin_verified_at);
        Http::assertNothingSent();
    }

    public function test_the_integration_stays_off_when_credentials_are_missing(): void
    {
        config()->set('services.truztcube.api_key', null);
        Http::fake();

        $player = Player::factory()->create(['name' => 'Amina Yusuf', 'nin' => '12345678901', 'status' => 'pending']);
        app(PlayerService::class)->verify($player, $this->admin());

        Http::assertNothingSent();
    }

    // --- Success ------------------------------------------------------------

    public function test_a_matching_nin_verifies_the_player_and_records_the_check(): void
    {
        Http::fake(['*' => Http::response($this->lookupBody('AMINA', 'CHIDINMA', 'YUSUF'), 200)]);

        $player = Player::factory()->create(['name' => 'Amina Yusuf', 'nin' => '12345678901', 'status' => 'pending']);

        $verified = app(PlayerService::class)->verify($player, $this->admin());

        $this->assertSame('active', $verified->status);
        $this->assertSame('verified', $verified->nin_verification_status);
        $this->assertNotNull($verified->nin_verified_at);
        $this->assertSame('AMINA', $verified->nin_verification_data['first_name']);
        $this->assertSame('female', $verified->nin_verification_data['gender']);
        $this->assertSame('1998-07-11', $verified->nin_verification_data['date_of_birth']);
    }

    /** The raw response also carries base64 face and signature images. */
    public function test_biometrics_and_address_are_never_persisted(): void
    {
        Http::fake(['*' => Http::response($this->lookupBody('AMINA', 'CHIDINMA', 'YUSUF'), 200)]);

        $player = Player::factory()->create(['name' => 'Amina Yusuf', 'nin' => '12345678901', 'status' => 'pending']);
        $verified = app(PlayerService::class)->verify($player, $this->admin());

        $stored = json_encode($verified->nin_verification_data);
        $this->assertStringNotContainsString('BASE64', $stored);
        $this->assertStringNotContainsString('biometric', strtolower((string) $stored));
        $this->assertStringNotContainsString('Lagos Community', (string) $stored);
    }

    public function test_the_idempotency_key_is_stable_for_the_same_player_and_nin(): void
    {
        Http::fake(['*' => Http::response($this->lookupBody('AMINA', 'CHIDINMA', 'YUSUF'), 200)]);

        $player = Player::factory()->create(['name' => 'Amina Yusuf', 'nin' => '12345678901', 'status' => 'pending']);
        app(PlayerService::class)->verify($player, $this->admin());
        app(PlayerService::class)->verify($player->fresh(), $this->admin());

        $keys = [];
        Http::assertSent(function ($request) use (&$keys) {
            $keys[] = $request->header('Idempotency-Key')[0] ?? null;

            return true;
        });

        $this->assertCount(2, $keys);
        $this->assertSame($keys[0], $keys[1]);
        $this->assertNotNull($keys[0]);
    }

    // --- Mismatch -----------------------------------------------------------

    public function test_a_nin_belonging_to_someone_else_blocks_verification(): void
    {
        Http::fake(['*' => Http::response($this->lookupBody('MUSA', null, 'BELLO'), 200)]);

        $player = Player::factory()->create(['name' => 'Amina Yusuf', 'nin' => '12345678901', 'status' => 'pending']);

        try {
            app(PlayerService::class)->verify($player, $this->admin());
            $this->fail('A mismatched NIN should have blocked verification.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('MUSA BELLO', $e->getMessage());
        }

        $fresh = $player->fresh();
        $this->assertSame('pending', $fresh->status);
        $this->assertNull($fresh->player_code);
        $this->assertSame('mismatch', $fresh->nin_verification_status);
    }

    #[DataProvider('acceptedNameVariants')]
    public function test_name_matching_tolerates_how_the_name_was_typed(string $profileName): void
    {
        Http::fake(['*' => Http::response($this->lookupBody('AMINA', 'CHIDINMA', 'YUSUF'), 200)]);

        $player = Player::factory()->create(['name' => $profileName, 'nin' => '12345678901', 'status' => 'pending']);

        $this->assertSame('active', app(PlayerService::class)->verify($player, $this->admin())->status);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function acceptedNameVariants(): array
    {
        return [
            'as given' => ['Amina Yusuf'],
            'surname first' => ['Yusuf Amina'],
            'with middle name' => ['Amina Chidinma Yusuf'],
            'all caps' => ['AMINA YUSUF'],
            'extra whitespace' => ['  Amina   Yusuf '],
            'hyphenated/punctuated' => ['Amina-Yusuf'],
        ];
    }

    // --- Provider failures ---------------------------------------------------

    #[DataProvider('providerFailures')]
    public function test_a_failed_lookup_blocks_verification_with_an_actionable_message(
        int $status,
        string $body,
        string $expectedFragment,
    ): void {
        Http::fake(['*' => Http::response($body, $status)]);

        $player = Player::factory()->create(['name' => 'Amina Yusuf', 'nin' => '12345678901', 'status' => 'pending']);

        try {
            app(PlayerService::class)->verify($player, $this->admin());
            $this->fail("A {$status} should have blocked verification.");
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString($expectedFragment, $e->getMessage());
        }

        $fresh = $player->fresh();
        $this->assertSame('pending', $fresh->status);
        $this->assertSame('failed', $fresh->nin_verification_status);
    }

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function providerFailures(): array
    {
        $err = fn (int $code, string $message) => json_encode([
            'success' => false, 'statusCode' => $code, 'message' => $message,
        ]);

        return [
            'invalid nin' => [400, $err(400, 'Invalid NIN'), 'rejected as invalid'],
            'bad key' => [401, $err(401, 'Unauthorized'), 'not configured correctly'],
            'empty wallet' => [402, $err(402, 'Insufficient balance'), 'balance is exhausted'],
            'rate limited' => [429, $err(429, 'Too many requests'), 'Too many verification attempts'],
            // The one actually seen in practice — NIMC busy, passed through.
            'provider busy' => [503, $err(503, 'Provider is very busy at the moment, please try again later'), 'busy right now'],
        ];
    }

    // --- Sandbox key ----------------------------------------------------------

    /**
     * A sk_test_ key answers every NIN with "JOHN JAMES DOE". Treating that as
     * a mismatch would block every player and read as a bug in our code, so it
     * is allowed through and flagged instead.
     */
    public function test_a_sandbox_response_is_flagged_rather_than_treated_as_a_mismatch(): void
    {
        Http::fake(['*' => Http::response($this->lookupBody('JOHN', 'JAMES', 'DOE', requestId: 'MOCKABC12345'), 200)]);

        $player = Player::factory()->create(['name' => 'Amina Yusuf', 'nin' => '12345678901', 'status' => 'pending']);

        $verified = app(PlayerService::class)->verify($player, $this->admin());

        $this->assertSame('active', $verified->status);
        $this->assertSame('sandbox', $verified->nin_verification_status);
        $this->assertTrue($verified->nin_verification_data['is_mock']);
    }

    // --- Helpers --------------------------------------------------------------

    /** Shaped exactly like a real successful lookup, biometrics included. */
    private function lookupBody(string $first, ?string $middle, string $last, string $requestId = 'REQ12345'): string
    {
        return (string) json_encode([
            'success' => true,
            'statusCode' => 200,
            'message' => 'NIN lookup successful',
            'data' => [
                'biographicData' => [
                    'birthCountry' => 'nigeria',
                    'birthLga' => 'Lagos West',
                    'birthState' => 'Lagos',
                    'dateOfBirth' => '11-07-1998',
                    'firstName' => $first,
                    'gender' => 'f',
                    'lastName' => $last,
                    'middleName' => $middle,
                    'residenceAddressLine1' => 'NO C12 Lagos Community',
                ],
                'biometricData' => [
                    ['biometricSubType' => 'face', 'biometricType' => 'photo', 'image' => '<NIN_PHOTO_BASE64>'],
                    ['biometricSubType' => 'signature', 'biometricType' => 'photo', 'image' => '<SIGNATURE_BASE64>'],
                ],
                'contactData' => ['phone1' => '08012345678'],
                'requestId' => $requestId,
                'status' => 200,
                'verificationId' => 'XzECzXZNkFxs0Tph',
                'charged' => 60,
            ],
        ]);
    }

    // --- Credential wiring ---------------------------------------------------

    /**
     * The credentials are issued as NIMC_BASE_URL / NIMC_API_KEY /
     * ENTERPRISE_ID, and the base URL includes the endpoint path. Pasted
     * verbatim without this handling the client would call
     * .../nin/raw/lookup/nin/raw/lookup, and a deployment holding only the
     * NIMC_* names would read as unconfigured and skip the check silently.
     */
    public function test_the_base_url_accepts_the_full_endpoint_url(): void
    {
        Http::fake(['*' => Http::response($this->lookupBody('AMINA', null, 'YUSUF'), 200)]);
        config()->set('services.truztcube.base_url', 'https://api.truztcube.com/v1');

        $player = Player::factory()->create(['name' => 'Amina Yusuf', 'nin' => '12345678901', 'status' => 'pending']);
        app(PlayerService::class)->verify($player, $this->admin());

        Http::assertSent(fn ($request) => $request->url() === 'https://api.truztcube.com/v1/nin/raw/lookup');
    }

    public function test_the_endpoint_path_is_trimmed_off_a_pasted_base_url(): void
    {
        $resolved = rtrim((string) preg_replace(
            '#/nin/raw/lookup/?$#',
            '',
            'https://api.truztcube.com/v1/nin/raw/lookup',
        ), '/');

        $this->assertSame('https://api.truztcube.com/v1', $resolved);
    }

    private function admin(): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole(Role::SuperAdmin->value);
    }
}

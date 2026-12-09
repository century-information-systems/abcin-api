<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Role;
use App\Mail\OtpMail;
use App\Models\Otp;
use App\Models\User;
use App\Rules\NigerianPhone;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class AuthService
{
    public function __construct(
        private readonly ClubService $clubService,
        private readonly PlayerService $playerService,
    ) {}

    /**
     * Create the User and its role assignment, then issue an OTP — unless
     * no email was given, in which case there's nowhere to send a code, so
     * the account is activated immediately instead of sitting pending
     * verification forever. Phone is always required, so every account
     * still has at least one identifier to log in with. For a Club
     * registration the club, its chairman and any other officials are
     * created in the same transaction (M3); for a Player registration the
     * Player profile is created the same way (M4) — if anything fails, the
     * uploaded files (club only) are deleted too so no orphans are left
     * behind.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws \InvalidArgumentException
     */
    public function register(array $data): User
    {
        try {
            return DB::transaction(function () use ($data) {
                $user = User::create([
                    'name' => $data['name'],
                    'email' => $data['email'] ?? null,
                    'phone' => $data['phone'],
                    'password' => Hash::make($data['password']),
                    'status' => 'pending',
                ]);

                $user->assignRole($data['type']);

                if ($data['type'] === Role::Club->value) {
                    $this->clubService->createForUser($user, $data);
                } elseif ($data['type'] === Role::Player->value) {
                    $this->playerService->createForUser($user, $data);
                }

                Log::info("User registered: {$user->id} ({$data['type']})");

                if ($user->email) {
                    $this->issueAndSendOtp($user->fresh());
                } else {
                    $user->forceFill(['status' => 'active'])->save();
                    Log::info("User activated without OTP (no email on file): {$user->id}");
                }

                return $user->fresh(['club', 'player']);
            });
        } catch (\Throwable $e) {
            $this->clubService->discardStoredFiles();

            throw $e;
        }
    }

    /**
     * One account = one role — the login form itself is generic (no
     * Club/Player toggle, per the Figma design); the account's own role
     * (assigned at Register) is what the client uses to route after login.
     * The identifier matches either email or phone — a user who registered
     * with no email has no other way in.
     *
     * @throws \InvalidArgumentException
     */
    public function login(string $identifier, string $password): array
    {
        // Phones are stored normalized to +234 form (see NigerianPhone);
        // a login typed in the local 0-prefixed form must match the same
        // way, or it would never find the stored row.
        $normalizedIdentifier = NigerianPhone::normalize($identifier);

        $user = User::where('email', $identifier)
            ->orWhere('phone', $identifier)
            ->orWhere('phone', $normalizedIdentifier)
            ->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw new \InvalidArgumentException('These credentials do not match our records.');
        }

        if ($user->status === 'suspended') {
            throw new \InvalidArgumentException('This account has been suspended. Please contact ABCIN.');
        }

        if ($user->status !== 'active') {
            throw new \InvalidArgumentException('Your account is not yet active. Please verify your email first.');
        }

        $token = $user->createToken('abcin')->plainTextToken;

        Log::info("User logged in: {$user->id}");

        return ['token' => $token, 'user' => $user];
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function verifyOtp(int $userId, string $code): User
    {
        $user = User::findOrFail($userId);

        $otp = $user->otps()->whereNull('consumed_at')->latest()->first();

        if (! $otp || ! $otp->isValid() || ! hash_equals($otp->code, $code)) {
            throw new \InvalidArgumentException('That code is invalid or has expired.');
        }

        return DB::transaction(function () use ($otp, $user) {
            $otp->consume();
            $user->forceFill(['status' => 'active'])->save();

            Log::info("User verified via OTP: {$user->id}");

            return $user->fresh();
        });
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function resendOtp(int $userId): User
    {
        $user = User::findOrFail($userId);

        if (! $user->email) {
            throw new \InvalidArgumentException('This account has no email on file — there is no code to resend.');
        }

        $this->issueAndSendOtp($user);

        return $user;
    }

    private function issueAndSendOtp(User $user): void
    {
        $otp = Otp::issueFor($user);

        Mail::to($user->email)->queue(new OtpMail($otp));
    }

    /**
     * The user's current OTP, in local dev and staging only — otps.code is
     * plaintext (not hashed), so this must never reach a response in
     * production. Lets the register/resend endpoints hand the code straight
     * back so the frontend can prefill the verify form instead of a dev (or
     * a tester on staging) digging through mail logs each time.
     */
    public function devOtpCodeFor(User $user): ?string
    {
        if (! app()->environment(['local', 'staging'])) {
            return null;
        }

        return $user->otps()->whereNull('consumed_at')->latest()->value('code');
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();

        Log::info("User logged out: {$user->id}");
    }

    public function sendResetLink(string $email): void
    {
        Password::sendResetLink(['email' => $email]);
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function resetPassword(string $email, string $token, string $password): void
    {
        $status = Password::reset(
            ['email' => $email, 'token' => $token, 'password' => $password],
            function (User $user, string $password) {
                $user->forceFill(['password' => Hash::make($password)])->save();

                event(new PasswordReset($user));

                Log::info("Password reset for user: {$user->id}");
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw new \InvalidArgumentException(__($status));
        }
    }

    /**
     * The authenticated self-service path — covers both an ordinary
     * "change my password" and the forced change an imported player hits
     * on first login (current password is still required either way; an
     * imported player's current password is simply their own phone
     * number, which they already just typed in to log in).
     *
     * @throws \InvalidArgumentException
     */
    public function changePassword(User $user, string $currentPassword, string $newPassword): void
    {
        if (! Hash::check($currentPassword, $user->password)) {
            throw new \InvalidArgumentException('Your current password is incorrect.');
        }

        $user->forceFill(['password' => Hash::make($newPassword), 'must_change_password' => false])->save();

        Log::info("Password changed for user: {$user->id}");
    }

    /**
     * Find-or-create a user from a verified Google profile and log them in.
     * ABCIN only allows Google sign-in for the Player role.
     */
    public function loginWithGoogle(string $googleId, string $email, string $name): array
    {
        $user = User::where('email', $email)->first();

        if (! $user) {
            $user = DB::transaction(function () use ($email, $name) {
                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'phone' => '',
                    'password' => Hash::make(Str::random(32)),
                    'status' => 'active', // Google already verified the email
                ]);

                $user->assignRole('player');

                Log::info("User registered via Google: {$user->id}");

                return $user;
            });
        }

        $token = $user->createToken('abcin')->plainTextToken;

        Log::info("User logged in via Google: {$user->id}");

        return ['token' => $token, 'user' => $user];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\ResendOtpRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Http\Requests\VerifyOtpRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;

class AuthController extends Controller
{
    public function __construct(protected AuthService $authService) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        try {
            $user = $this->authService->register($request->validated());

            $message = $user->status === 'active'
                ? 'Registered. You can log in now.'
                : 'Registered. Check your email for a verification code.';

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => new UserResource($user),
                'dev_otp' => $this->authService->devOtpCodeFor($user),
            ], 201);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 400);
        } catch (\Exception $e) {
            Log::error('Failed to register user: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

            return response()->json(['success' => false, 'message' => 'Registration failed. Please try again.'], 500);
        }
    }

    public function login(LoginRequest $request): JsonResponse
    {
        try {
            $result = $this->authService->login(
                $request->string('identifier')->value(),
                $request->string('password')->value(),
            );

            return response()->json([
                'success' => true,
                'message' => 'Logged in.',
                'data' => [
                    'token' => $result['token'],
                    'user' => new UserResource($result['user']),
                ],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 400);
        } catch (\Exception $e) {
            Log::error('Failed to log in user: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

            return response()->json(['success' => false, 'message' => 'Login failed. Please try again.'], 500);
        }
    }

    public function verifyOtp(VerifyOtpRequest $request): JsonResponse
    {
        try {
            $user = $this->authService->verifyOtp(
                (int) $request->integer('user_id'),
                $request->string('code')->value(),
            );

            return response()->json([
                'success' => true,
                'message' => 'Account verified.',
                'data' => ['user' => new UserResource($user), 'verified' => true],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 400);
        } catch (\Exception $e) {
            Log::error('Failed to verify OTP: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

            return response()->json(['success' => false, 'message' => 'Verification failed. Please try again.'], 500);
        }
    }

    public function resendOtp(ResendOtpRequest $request): JsonResponse
    {
        try {
            $user = $this->authService->resendOtp((int) $request->integer('user_id'));

            return response()->json([
                'success' => true,
                'message' => 'A new code has been sent.',
                'dev_otp' => $this->authService->devOtpCodeFor($user),
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 400);
        } catch (\Exception $e) {
            Log::error('Failed to resend OTP: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

            return response()->json(['success' => false, 'message' => 'Could not resend the code. Please try again.'], 500);
        }
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return response()->json(['success' => true, 'message' => 'Logged out.']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['club', 'player', 'coordinator']);

        return response()->json([
            'success' => true,
            'data' => [
                'user' => new UserResource($user),
                'role' => $user->primaryRoleName(),
                'permissions' => $user->getAllPermissions()->pluck('name'),
            ],
        ]);
    }

    /** PATCH /auth/password — self-service change, also how a forced (must_change_password) change is cleared. */
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        try {
            $this->authService->changePassword(
                $request->user(),
                $request->string('current_password')->value(),
                $request->string('password')->value(),
            );

            return response()->json(['success' => true, 'message' => 'Password updated.']);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $this->authService->sendResetLink($request->string('email')->value());

        // Always a generic success message — don't reveal whether the email exists.
        return response()->json(['success' => true, 'message' => 'If that email exists, a reset link has been sent.']);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        try {
            $this->authService->resetPassword(
                $request->string('email')->value(),
                $request->string('token')->value(),
                $request->string('password')->value(),
            );

            return response()->json(['success' => true, 'message' => 'Password reset. You can now log in.']);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    public function googleRedirect(): JsonResponse
    {
        $url = Socialite::driver('google')->stateless()->redirect()->getTargetUrl();

        return response()->json(['success' => true, 'data' => ['url' => $url]]);
    }

    public function googleCallback(): JsonResponse
    {
        try {
            $googleUser = Socialite::driver('google')->stateless()->user();

            $result = $this->authService->loginWithGoogle($googleUser->getId(), $googleUser->getEmail(), $googleUser->getName());

            return response()->json([
                'success' => true,
                'message' => 'Logged in.',
                'data' => ['token' => $result['token'], 'user' => new UserResource($result['user'])],
            ]);
        } catch (\Exception $e) {
            Log::error('Google login failed: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

            return response()->json(['success' => false, 'message' => 'Google sign-in failed. Please try again.'], 500);
        }
    }
}

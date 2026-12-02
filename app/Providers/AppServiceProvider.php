<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // This is an API-only app — there's no `password.reset` web route
        // to build the notification link against, so point it at the
        // Angular app's reset-password page instead (M1 frontend tasks).
        ResetPassword::createUrlUsing(function ($notifiable, string $token) {
            $origins = config('cors.allowed_origins', []);
            $frontendUrl = rtrim((string) ($origins[0] ?? config('app.url')), '/');

            return sprintf(
                '%s/auth/reset-password?token=%s&email=%s',
                $frontendUrl,
                $token,
                urlencode($notifiable->getEmailForPasswordReset()),
            );
        });
    }
}

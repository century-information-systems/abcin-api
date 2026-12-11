<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Club;
use App\Models\Leader;
use App\Models\Membership;
use App\Models\NewsArticle;
use App\Models\Payment;
use App\Models\Player;
use App\Models\TournamentPayment;
use App\Models\User;
use App\Observers\SensitiveActionObserver;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        foreach ([Club::class, Player::class, Membership::class, Payment::class, TournamentPayment::class, NewsArticle::class, Leader::class] as $model) {
            $model::observe(SensitiveActionObserver::class);
        }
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

        $this->configureApiDocs();
    }

    /**
     * API docs (Dedoc Scramble), same setup as the other Century APIs:
     * interactive UI at /docs/v1/api, OpenAPI JSON at /docs/v1/api.json.
     * Open to everyone when APP_ENV=local; elsewhere only to the emails in
     * SCRAMBLE_DOCS_EMAILS (see config/scramble.php).
     */
    private function configureApiDocs(): void
    {
        Scramble::configure()
            ->expose(
                ui: '/docs/v1/api',
                document: '/docs/v1/api.json',
            )
            // Bearer auth on every operation except routes without an
            // `auth:` middleware (login, register, OTP, health...).
            ->withOperationTransformers(function (Operation $operation, RouteInfo $routeInfo) {
                $hasAuthMiddleware = collect($routeInfo->route->gatherMiddleware())
                    ->contains(fn ($m) => is_string($m) && Str::startsWith($m, 'auth:'));

                if (! $hasAuthMiddleware) {
                    $operation->security = [];
                }
            })
            ->withDocumentTransformers(function (OpenApi $openApi) {
                $openApi->secure(SecurityScheme::http('bearer'));
            });

        Gate::define('viewApiDocs', function (User $user) {
            $allowed = config('scramble.allowed_doc_viewer_emails', []);

            return $allowed !== [] && in_array($user->email, $allowed, true);
        });
    }
}

<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Pure JSON API — there is no "login" web route to redirect an
        // unauthenticated request to, and `expectsJson()` can't be relied
        // on for every client (a curl call or anything not setting
        // `Accept: application/json` would otherwise crash trying to
        // resolve a `login` route that doesn't exist). Never redirect:
        // always fall through to the default 401 JSON response.
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Every /api/* error is JSON, even without an `Accept: application/json`
        // header (validation 422s keep Laravel's {message, errors} shape).
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        });

        // A Service throws this for a user-facing business-rule failure
        // (e.g. "this article is already published") — same envelope as
        // every other error, not a 500.
        $exceptions->render(function (InvalidArgumentException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 400);
            }
        });

        // Policy denials (Gate::authorize) — same envelope as other errors.
        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['success' => false, 'message' => 'You are not allowed to do that.'], 403);
            }
        });

        // Unknown route or missing model ({club} / {membership} not found).
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['success' => false, 'message' => 'Not found.'], 404);
            }
        });
    })->create();

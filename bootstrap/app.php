<?php

use App\Exceptions\ApiError;
use App\Http\Middleware\AuthRequired;
use App\Http\Middleware\RequirePerm;
use App\Http\Middleware\RequireSetup;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        /* The three guards the Express build mounted by hand. `perm` takes the
           permission as a parameter: ->middleware('perm:manage_products'). */
        $middleware->alias([
            'auth.required' => AuthRequired::class,
            'perm' => RequirePerm::class,
            'setup.required' => RequireSetup::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        /* Every /api/* response is JSON, including the ones Laravel would
           normally render as an HTML error page. */
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        /* ApiError carries its own status and body shape — { error, details?,
           code?, errors? } — and the client branches on `code` and renders
           `error` verbatim in a toast, so it is reproduced exactly. */
        $exceptions->render(function (ApiError $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json($e->toBody(), $e->status);
            }

            return null;
        });

        /* The public marketing endpoints (routes/api.php) carry a rate limit,
           and ThrottleRequests raises a plain 429 whose body is Laravel's
           `{ message }`. Every client here reads `error` — lib/api.js falls back
           to "Request failed (429)" otherwise — so it is restated in this API's
           own shape, with a sentence a seller can act on rather than a status. */
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'error' => 'That is a lot of tries in a short time. Wait a minute and send it once more.',
                    'code' => 'RATE_LIMITED',
                ], 429, array_intersect_key($e->getHeaders(), array_flip(['Retry-After'])));
            }

            return null;
        });

        /* An unknown /api/* path answered `{ error: 'Not found' }` with a 404,
           not Laravel's HTML page. Anything outside /api falls through to the
           SPA catch-all in routes/web.php. */
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['error' => 'Not found'], 404);
            }

            return null;
        });
    })->create();

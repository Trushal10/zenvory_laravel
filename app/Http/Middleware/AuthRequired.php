<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiError;
use App\Models\User;
use App\Support\Jwt;
use Closure;
use Illuminate\Http\Request;

/**
 * Port of middleware/auth.js authRequired.
 *
 * Resolves the bearer token to a user row and stashes it on the request, where
 * every controller and the setup gate read it from. Gated modules stack
 * [auth.required, setup.required] and the route group also lists auth.required,
 * so the early return keeps a single request from costing two user lookups —
 * exactly the short-circuit the Express version had.
 */
class AuthRequired
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->attributes->has('zv.user')) {
            return $next($request);
        }

        $header = (string) $request->header('Authorization', '');
        $token = str_starts_with($header, 'Bearer ') ? substr($header, 7) : null;

        if ($token === null || $token === '') {
            throw new ApiError(401, 'Sign in to continue');
        }

        $claims = Jwt::verify($token);
        if ($claims === null) {
            throw new ApiError(401, 'Session expired — sign in again');
        }

        $user = User::find($claims['sub'] ?? '');
        if (!$user || $user->status === 'disabled') {
            throw new ApiError(401, 'Account unavailable');
        }

        $request->attributes->set('zv.user', $user);
        $request->attributes->set('zv.ws', $user->workspace_id);

        return $next($request);
    }
}

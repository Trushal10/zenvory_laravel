<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiError;
use App\Support\Helpers;
use Closure;
use Illuminate\Http\Request;

/**
 * Port of middleware/auth.js requirePerm.
 *
 * Used as a route middleware parameter: ->middleware('perm:manage_products').
 * The message keeps the role name in it, because the client surfaces it
 * verbatim in a toast.
 */
class RequirePerm
{
    public function handle(Request $request, Closure $next, string $perm)
    {
        $user = $request->attributes->get('zv.user');

        if (!$user || !Helpers::can($user->role, $perm)) {
            $role = $user->role ?? 'unknown';
            throw new ApiError(403, "Your role ({$role}) can't do this");
        }

        return $next($request);
    }
}

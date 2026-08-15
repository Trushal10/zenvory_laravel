<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiError;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The business-setup gate. Port of middleware/setup.js.
 *
 * A workspace that has not finished the setup wizard cannot reach any module —
 * orders, returns, claims, inventory, job works, P&L, uploads, alerts, reports,
 * the dashboard, or team/plan management. Hiding the menu in the client is not
 * enough: editing the URL or calling the API with curl has to fail too, so the
 * check lives here and is mounted alongside auth.required in routes/api.php.
 *
 * The 403 body carries code: "SETUP_REQUIRED" so the client can react to a
 * stable code instead of matching on the message text.
 *
 * Deliberately NOT gated: the whole /auth group (the client reads GET /auth/me
 * to learn the state, and signing out must always work), GET and PATCH
 * /workspace, and the /workspace/setup endpoints. The two workspace areas that
 * ARE gated — team and plan management — carry this middleware on their own
 * routes.
 */
class RequireSetup
{
    public function handle(Request $request, Closure $next)
    {
        $wsId = $request->attributes->get('zv.ws');
        if (!$wsId) {
            throw new ApiError(401, 'Sign in to continue');
        }

        $ws = DB::selectOne('SELECT setup_completed FROM workspaces WHERE id = ?', [$wsId]);
        if (!$ws) {
            throw new ApiError(401, 'Account unavailable');
        }

        if ((int) $ws->setup_completed === 1) {
            return $next($request);
        }

        throw new ApiError(
            403,
            'Finish your business setup before opening this part of Zenvory',
            null,
            'SETUP_REQUIRED'
        );
    }
}

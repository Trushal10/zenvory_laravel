<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiError;
use App\Models\User;
use App\Models\Workspace;
use App\Services\SetupValidator;
use App\Support\Helpers;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * Shared base for the API controllers.
 *
 * The Express handlers read `req.user` and `req.wsId`, which the auth middleware
 * had put there. Here the same two values live on the request's attribute bag
 * (set by App\Http\Middleware\AuthRequired) and these accessors read them back,
 * so every handler below reads as closely to its JavaScript original as PHP
 * allows.
 */
abstract class ApiController extends Controller
{
    /** The signed-in user row. */
    protected function user(Request $request): User
    {
        $user = $request->attributes->get('zv.user');
        if (!$user) {
            throw new ApiError(401, 'Sign in to continue');
        }

        return $user;
    }

    /** The workspace id every query is scoped by. */
    protected function wsId(Request $request): string
    {
        $ws = $request->attributes->get('zv.ws');
        if (!$ws) {
            throw new ApiError(401, 'Sign in to continue');
        }

        return $ws;
    }

    /** The workspace row, as a plain object (the shape the raw queries return). */
    protected function workspace(Request $request)
    {
        $ws = DB::selectOne('SELECT * FROM workspaces WHERE id = ?', [$this->wsId($request)]);
        if (!$ws) {
            throw new ApiError(401, 'Account unavailable');
        }

        return $ws;
    }

    /**
     * The workspace payload every endpoint that carries one returns.
     * Port of auth.js's workspaceOut().
     */
    protected function workspaceOut($ws): array
    {
        $plans = config('zenvory.plans');
        $plan = $plans[$ws->plan] ?? $plans['free'];

        $skuCount = (int) DB::selectOne(
            'SELECT COUNT(*) AS n FROM products WHERE workspace_id = ?',
            [$ws->id]
        )->n;

        $feeRate = $ws->est_fee_rate;

        $out = (array) $ws;

        /* Setup state. The client gates every /admin route on setup_completed,
           so these must be present on every payload that carries a workspace.
           0/1 like the rest of the API's flags (products.auto_created, etc). */
        $out['setup_completed'] = ((int) $ws->setup_completed === 1) ? 1 : 0;
        $out['setup_step'] = (int) ($ws->setup_step ?? 0);
        $out['marketplaces'] = Helpers::splitCsvList($ws->marketplaces); // stored comma-separated, sent as an array
        $out['est_fee_rate'] = is_numeric($feeRate) ? (float) $feeRate : SetupValidator::DEFAULT_EST_FEE_RATE;
        $out['city'] = $ws->city ?? null;
        $out['state'] = $ws->state ?? null;

        // numeric columns the client does arithmetic on
        $out['sku_limit'] = (int) $ws->sku_limit;
        $out['low_stock_default'] = (int) $ws->low_stock_default;
        $out['return_window_days'] = (int) $ws->return_window_days;
        $out['claim_window_days'] = (int) $ws->claim_window_days;
        $out['settle_wait_days'] = (int) $ws->settle_wait_days;
        $out['cover_days_target'] = (int) $ws->cover_days_target;

        $out['plan_info'] = array_merge($plan, ['key' => $ws->plan]);
        $out['sku_count'] = $skuCount;

        return $out;
    }
}

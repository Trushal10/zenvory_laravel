<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiError;
use App\Http\Requests\InviteMemberRequest;
use App\Models\User;
use App\Services\SetupValidator;
use App\Support\Helpers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Workspace settings, the business-setup wizard, mock billing and the team.
 * Port of routes/workspace.js.
 */
class WorkspaceController extends ApiController
{
    /* GET /workspace — reachable during setup: the wizard pre-fills from it */
    public function show(Request $request)
    {
        return response()->json([
            'workspace' => $this->workspaceOut($this->workspace($request)),
            'plans' => config('zenvory.plans'),
        ]);
    }

    /* PATCH /workspace — business details + operational thresholds */
    public function update(Request $request)
    {
        $allowed = ['name', 'legal_name', 'gstin', 'address', 'city', 'state', 'low_stock_default',
            'return_window_days', 'claim_window_days', 'settle_wait_days', 'cover_days_target'];

        $sets = [];
        $args = [];

        foreach ($allowed as $key) {
            if (!$request->has($key)) {
                continue;
            }
            $v = $request->input($key);
            if (str_ends_with($key, '_days') || str_ends_with($key, '_default') || str_ends_with($key, '_target')) {
                $v = max(0, min(365, (int) $v));
            }
            // $key comes from the allow-list above, never from the request body.
            $sets[] = "{$key} = ?";
            $args[] = $v;
        }

        if (!$sets) {
            throw new ApiError(422, 'Nothing to update');
        }

        $args[] = $this->wsId($request);
        DB::update('UPDATE workspaces SET ' . implode(', ', $sets) . ' WHERE id = ?', $args);

        return response()->json(['workspace' => $this->workspaceOut($this->workspace($request))]);
    }

    /* ---------------- business setup wizard ---------------- */

    /* PATCH /workspace/setup/progress — save a half-finished wizard so a refresh
       resumes where the seller left off. setup_step only ever moves forward. */
    public function saveProgress(Request $request)
    {
        $ws = $this->workspace($request);
        if ((int) $ws->setup_completed === 1) {
            throw self::alreadyDone();
        }

        ['values' => $values, 'errors' => $errors] = SetupValidator::validate($request->all(), partial: true);
        if ($errors) {
            return self::invalid($errors);
        }

        $extraSets = [];
        $extraArgs = [];

        $step = $request->input('step');
        if (is_numeric($step) && (int) $step == $step && (int) $step >= 0 && (int) $step <= 3) {
            $extraSets[] = 'setup_step = GREATEST(setup_step, ?)';
            $extraArgs[] = (int) $step;
        }

        if (!$values && !$extraSets) {
            throw new ApiError(422, 'Nothing to save');
        }

        return response()->json([
            'workspace' => $this->applySetupValues($this->wsId($request), $values, $extraSets, $extraArgs),
        ]);
    }

    /* POST /workspace/setup — finish setup and open the rest of the product */
    public function finishSetup(Request $request)
    {
        $ws = $this->workspace($request);
        if ((int) $ws->setup_completed === 1) {
            throw self::alreadyDone();
        }

        ['values' => $values, 'errors' => $errors] = SetupValidator::validate($request->all(), partial: false);
        if ($errors) {
            return self::invalid($errors);
        }

        $workspace = $this->applySetupValues(
            $this->wsId($request),
            $values,
            ['setup_completed = 1', 'setup_step = 3', 'completed_at = ?'],
            [Helpers::now()]
        );

        return response()->json(['workspace' => $workspace]);
    }

    /**
     * Write the validated columns and return the workspace in the usual shape.
     * `$values` keys come from SetupValidator, never from the request body, so
     * they are safe to build the SET clause from.
     */
    private function applySetupValues(string $wsId, array $values, array $extraSets = [], array $extraArgs = []): array
    {
        $sets = array_merge(
            array_map(static fn ($k) => "{$k} = ?", array_keys($values)),
            $extraSets
        );
        $args = array_merge(array_values($values), $extraArgs, [$wsId]);

        DB::update('UPDATE workspaces SET ' . implode(', ', $sets) . ' WHERE id = ?', $args);

        return $this->workspaceOut(DB::selectOne('SELECT * FROM workspaces WHERE id = ?', [$wsId]));
    }

    private static function invalid(array $errors)
    {
        return response()->json([
            'error' => 'Check the highlighted fields and try again',
            'errors' => $errors,
            'code' => 'SETUP_INVALID',
        ], 400);
    }

    private static function alreadyDone(): ApiError
    {
        return new ApiError(409, 'Business setup is already done for this workspace', null, 'SETUP_ALREADY_DONE');
    }

    /* POST /workspace/plan — change plan (mock billing; owner only) */
    public function changePlan(Request $request)
    {
        $plans = config('zenvory.plans');
        $plan = $request->input('plan');

        if (!$plan || !isset($plans[$plan])) {
            throw new ApiError(422, 'Unknown plan');
        }

        $skuCount = (int) DB::selectOne(
            'SELECT COUNT(*) AS n FROM products WHERE workspace_id = ?',
            [$this->wsId($request)]
        )->n;

        if ($skuCount > $plans[$plan]['skuLimit']) {
            throw new ApiError(409, "You have {$skuCount} SKUs — the {$plans[$plan]['label']} plan allows {$plans[$plan]['skuLimit']}. Archive some first.");
        }

        DB::update(
            'UPDATE workspaces SET plan = ?, sku_limit = ? WHERE id = ?',
            [$plan, $plans[$plan]['skuLimit'], $this->wsId($request)]
        );

        return response()->json(['workspace' => $this->workspaceOut($this->workspace($request))]);
    }

    /* ---------------- team (gated until setup is done) ---------------- */

    /* GET /workspace/team */
    public function team(Request $request)
    {
        $users = User::where('workspace_id', $this->wsId($request))->orderBy('created_at')->get();

        return response()->json(['members' => $users->map(fn ($u) => $u->toPublic())->all()]);
    }

    /* POST /workspace/team/invite */
    public function invite(InviteMemberRequest $request)
    {
        $name = trim((string) $request->input('name'));
        $email = strtolower((string) $request->input('email'));
        $role = (string) $request->input('role');

        if (DB::selectOne('SELECT id FROM users WHERE email = ?', [$email])) {
            throw new ApiError(409, 'A user with this email already exists');
        }

        $ws = $this->workspace($request);
        $plans = config('zenvory.plans');
        $seatLimit = $plans[$ws->plan]['seats'] ?? 2;

        $seatCount = (int) DB::selectOne(
            "SELECT COUNT(*) AS n FROM users WHERE workspace_id = ? AND status != 'disabled'",
            [$ws->id]
        )->n;

        if ($seatCount >= $seatLimit) {
            $label = $plans[$ws->plan]['label'];
            throw new ApiError(409, "Your {$label} plan includes {$seatLimit} seats. Upgrade to add more.");
        }

        $token = Helpers::uid('inv');
        $id = Helpers::uid('usr');

        DB::insert(
            "INSERT INTO users (id, workspace_id, name, email, role, status, invite_token)
             VALUES (?, ?, ?, ?, ?, 'invited', ?)",
            [$id, $ws->id, $name, $email, $role, $token]
        );

        return response()->json([
            'member' => User::find($id)->toPublic(),
            'invite_link' => "/accept-invite?token={$token}",
        ], 201);
    }

    /* PATCH /workspace/team/:id — change role / disable / re-enable */
    public function updateMember(Request $request, string $id)
    {
        $target = User::where('id', $id)->where('workspace_id', $this->wsId($request))->first();
        if (!$target) {
            throw new ApiError(404, 'Member not found');
        }
        if ($target->role === 'owner') {
            throw new ApiError(403, "The owner's access can't be changed");
        }

        $role = $request->input('role');
        $status = $request->input('status');

        if ($role) {
            if (!in_array($role, ['admin', 'manager', 'staff', 'viewer'], true)) {
                throw new ApiError(422, 'Invalid role');
            }
            if ($role === 'admin' && $this->user($request)->role !== 'owner') {
                throw new ApiError(403, 'Only the owner can grant admin');
            }
            DB::update('UPDATE users SET role = ? WHERE id = ?', [$role, $target->id]);
        }

        if ($status && in_array($status, ['active', 'disabled'], true)) {
            DB::update('UPDATE users SET status = ? WHERE id = ?', [$status, $target->id]);
        }

        return response()->json(['member' => User::find($target->id)->toPublic()]);
    }

    /* DELETE /workspace/team/:id */
    public function removeMember(Request $request, string $id)
    {
        $target = User::where('id', $id)->where('workspace_id', $this->wsId($request))->first();
        if (!$target) {
            throw new ApiError(404, 'Member not found');
        }
        if ($target->role === 'owner') {
            throw new ApiError(403, "The owner can't be removed");
        }

        DB::delete('DELETE FROM users WHERE id = ?', [$target->id]);

        return response()->json(['ok' => true]);
    }
}

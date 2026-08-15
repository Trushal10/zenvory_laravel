<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiError;
use App\Http\Requests\AcceptInviteRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Models\User;
use App\Support\Helpers;
use App\Support\Jwt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Auth and workspace lifecycle. Port of routes/auth.js.
 *
 * Passwords are bcrypt in the `password_hash` column, written originally by
 * bcryptjs. PHP's password_verify()/password_hash() read and write the same
 * format ($2y$ here, $2a$ there — both are accepted by both), so seeded logins
 * keep working and a password changed here still verifies under the old stack.
 */
class AuthController extends ApiController
{
    /* POST /auth/register — creates workspace + owner */
    public function register(RegisterRequest $request)
    {
        $name = trim((string) $request->input('name'));
        $email = strtolower((string) $request->input('email'));
        $phone = $request->input('phone');
        $password = (string) $request->input('password');
        $businessName = trim((string) $request->input('business_name', ''));

        if (DB::selectOne('SELECT id FROM users WHERE email = ?', [$email])) {
            throw new ApiError(409, 'An account with this email already exists');
        }

        $plans = config('zenvory.plans');
        $wsId = Helpers::uid('ws');

        /* setup_completed stays 0: a brand-new workspace has to finish the
           business setup wizard before any module opens (RequireSetup). */
        DB::insert(
            "INSERT INTO workspaces (id, name, plan, sku_limit, setup_completed, setup_step) VALUES (?, ?, 'free', ?, 0, 0)",
            [$wsId, $businessName !== '' ? $businessName : explode(' ', $name)[0] . "'s Store", $plans['free']['skuLimit']]
        );

        $userId = Helpers::uid('usr');
        DB::insert(
            "INSERT INTO users (id, workspace_id, name, email, phone, password_hash, role, status, last_login)
             VALUES (?, ?, ?, ?, ?, ?, 'owner', 'active', ?)",
            [$userId, $wsId, $name, $email, $phone ?: null, self::hash($password), Helpers::now()]
        );

        $user = User::find($userId);
        $ws = DB::selectOne('SELECT * FROM workspaces WHERE id = ?', [$wsId]);

        return response()->json([
            'token' => Jwt::sign($user),
            'user' => $user->toPublic(),
            'workspace' => $this->workspaceOut($ws),
        ], 201);
    }

    /* POST /auth/login */
    public function login(Request $request)
    {
        $email = strtolower((string) $request->input('email', ''));
        $user = User::where('email', $email)->first();

        if (!$user || !$user->password_hash || !password_verify((string) $request->input('password', ''), $user->password_hash)) {
            throw new ApiError(401, 'Email or password is incorrect');
        }
        if ($user->status === 'disabled') {
            throw new ApiError(403, 'This account has been disabled');
        }

        DB::update('UPDATE users SET last_login = ?, status = ? WHERE id = ?', [Helpers::now(), 'active', $user->id]);
        $user->refresh();

        $ws = DB::selectOne('SELECT * FROM workspaces WHERE id = ?', [$user->workspace_id]);

        return response()->json([
            'token' => Jwt::sign($user),
            'user' => $user->toPublic(),
            'workspace' => $this->workspaceOut($ws),
        ]);
    }

    /* POST /auth/accept-invite */
    public function acceptInvite(AcceptInviteRequest $request)
    {
        $token = (string) $request->input('token');

        $user = User::where('invite_token', $token)->where('status', 'invited')->first();
        if (!$user) {
            throw new ApiError(400, 'This invite link is invalid or was already used');
        }

        DB::update(
            "UPDATE users SET password_hash = ?, status = 'active', invite_token = NULL, last_login = ? WHERE id = ?",
            [self::hash((string) $request->input('password')), Helpers::now(), $user->id]
        );

        $fresh = User::find($user->id);
        $ws = DB::selectOne('SELECT * FROM workspaces WHERE id = ?', [$fresh->workspace_id]);

        return response()->json([
            'token' => Jwt::sign($fresh),
            'user' => $fresh->toPublic(),
            'workspace' => $this->workspaceOut($ws),
        ]);
    }

    /* POST /auth/forgot — issues a reset token (delivered out-of-band; returned in dev) */
    public function forgot(Request $request)
    {
        $email = strtolower((string) $request->input('email', ''));
        $user = User::where('email', $email)->first();

        if ($user) {
            $token = Helpers::uid('rst');
            DB::update(
                'UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = ?',
                [$token, Helpers::addDays(null, 1), $user->id]
            );
            Log::info("[password-reset] {$email} → /reset-password?token={$token}");

            if (config('app.env') !== 'production') {
                return response()->json(['ok' => true, 'dev_reset_token' => $token]);
            }
        }

        return response()->json(['ok' => true]); // never reveal whether the email exists
    }

    /* POST /auth/reset */
    public function reset(ResetPasswordRequest $request)
    {
        $user = User::where('reset_token', (string) $request->input('token'))->first();

        if (!$user || ($user->reset_expires && $user->reset_expires < gmdate('Y-m-d'))) {
            throw new ApiError(400, 'This reset link is invalid or expired');
        }

        DB::update(
            'UPDATE users SET password_hash = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?',
            [self::hash((string) $request->input('password')), $user->id]
        );

        return response()->json(['ok' => true]);
    }

    /* GET /auth/me */
    public function me(Request $request)
    {
        return response()->json([
            'user' => $this->user($request)->toPublic(),
            'workspace' => $this->workspaceOut($this->workspace($request)),
        ]);
    }

    /* PATCH /auth/me — profile + password change */
    public function updateMe(Request $request)
    {
        $me = $this->user($request);

        $name = $request->input('name');
        $phone = $request->input('phone');
        $currentPassword = $request->input('current_password');
        $newPassword = $request->input('new_password');

        if ($newPassword) {
            if (!password_verify((string) ($currentPassword ?? ''), (string) $me->password_hash)) {
                throw new ApiError(400, 'Current password is incorrect');
            }
            if (strlen($newPassword) < 8) {
                throw new ApiError(422, 'New password needs 8+ characters');
            }
            DB::update('UPDATE users SET password_hash = ? WHERE id = ?', [self::hash($newPassword), $me->id]);
        }

        if ($name || $request->has('phone')) {
            DB::update(
                'UPDATE users SET name = COALESCE(?, name), phone = COALESCE(?, phone) WHERE id = ?',
                [$name ? trim($name) : null, $phone, $me->id]
            );
        }

        return response()->json(['user' => User::find($me->id)->toPublic()]);
    }

    /** bcrypt, cost 10 — the cost bcryptjs used, so hashes stay interchangeable. */
    private static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
    }
}

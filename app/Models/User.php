<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A workspace member.
 *
 * Deliberately NOT extending Laravel's Authenticatable: authentication here is
 * the JWT the Express build issued (see Support\Jwt and the AuthRequired
 * middleware), not a session guard, and the password column is `password_hash`
 * holding a bcrypt digest written by bcryptjs. PHP's password_verify() reads
 * $2a$/$2b$/$2y$ interchangeably, so the seeded logins keep working untouched.
 */
class User extends ZenvoryModel
{
    protected $table = 'users';

    protected $hidden = ['password_hash', 'invite_token', 'reset_token'];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'workspace_id');
    }

    /** The permission list for this user's role. */
    public function permissions(): array
    {
        return config('zenvory.permissions')[$this->role] ?? [];
    }

    /** The public shape every auth/team endpoint returns. Port of publicUser(). */
    public function toPublic(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role,
            'status' => $this->status,
            'workspace_id' => $this->workspace_id,
            'last_login' => $this->last_login,
            'permissions' => $this->permissions(),
        ];
    }
}

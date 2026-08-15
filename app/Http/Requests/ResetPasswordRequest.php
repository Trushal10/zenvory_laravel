<?php

namespace App\Http\Requests;

/** POST /auth/reset. */
class ResetPasswordRequest extends ApiFormRequest
{
    protected string $failureMessage = 'Reset token and a password of 8+ characters are required';

    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8'],
        ];
    }
}

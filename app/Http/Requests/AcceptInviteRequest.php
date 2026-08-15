<?php

namespace App\Http\Requests;

/** POST /auth/accept-invite. */
class AcceptInviteRequest extends ApiFormRequest
{
    protected string $failureMessage = 'Invite token and a password of 8+ characters are required';

    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8'],
        ];
    }
}

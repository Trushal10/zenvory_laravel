<?php

namespace App\Http\Requests;

/** POST /workspace/team/invite. */
class InviteMemberRequest extends ApiFormRequest
{
    protected string $failureMessage = 'Name, email, and a role (admin, manager, staff, viewer) are required';

    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
            'email' => ['required', 'string'],
            'role' => ['required', 'in:admin,manager,staff,viewer'],
        ];
    }
}

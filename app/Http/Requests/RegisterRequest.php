<?php

namespace App\Http\Requests;

/**
 * POST /auth/register.
 *
 * The email rule is `regex` rather than Laravel's `email`, deliberately: the
 * Express build tested /^[^\s@]+@[^\s@]+\.[^\s@]+$/, and Laravel's stricter
 * RFC/DNS-aware validator would start rejecting addresses that could register
 * before the cutover.
 */
class RegisterRequest extends ApiFormRequest
{
    protected string $failureMessage = 'Name, a valid email, and a password of 8+ characters are required';

    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
            'email' => ['required', 'string', 'regex:/^[^\s@]+@[^\s@]+\.[^\s@]+$/'],
            'password' => ['required', 'string', 'min:8'],
            'phone' => ['nullable', 'string'],
            'business_name' => ['nullable', 'string'],
        ];
    }
}

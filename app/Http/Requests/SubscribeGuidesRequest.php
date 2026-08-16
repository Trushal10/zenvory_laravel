<?php

namespace App\Http\Requests;

/**
 * POST /leads/subscribe — the guides list on /guides.
 *
 * One field and a honeypot. $withFieldErrors is on so the single input can be
 * marked in place rather than the page having to guess which of its two controls
 * the sentence is about.
 */
class SubscribeGuidesRequest extends ApiFormRequest
{
    protected string $failureMessage = 'That address did not look right. Check it and try again.';

    protected bool $withFieldErrors = true;

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => strtolower(trim((string) $this->input('email', '')))]);
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:255', 'regex:/^[^\s@]+@[^\s@]+\.[^\s@]+$/'],
            'company_website' => ['nullable', 'string', 'max:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Enter your email address.',
            'email.regex' => 'That email address looks incomplete.',
            'company_website.max' => 'That did not send. Try once more.',
        ];
    }
}

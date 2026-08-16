<?php

namespace App\Http\Requests;

/**
 * POST /leads — the public /contact enquiry form.
 *
 * $withFieldErrors is on, unlike most requests here, because this form renders
 * an error under every input and a summary above the fieldset. A single combined
 * sentence would leave the client guessing which field to mark, and Contact.vue's
 * own validation already produces the same per-field shape — so a submission
 * that slips past it (autofill, a paste, a slow-JS post) lands on identical
 * markup rather than a different one.
 *
 * Every key in rules() is therefore a field id the form actually renders. That
 * is why the WhatsApp number is normalised in place rather than validated
 * through a second `whatsapp_digits` key: an error against a key the client has
 * no input for would show in the summary and mark nothing.
 *
 * The email rule is `regex` rather than Laravel's `email` for the reason
 * RegisterRequest gives — the front end tests /^[^\s@]+@[^\s@]+\.[^\s@]+$/, and
 * a stricter server rule would reject addresses the form has already accepted.
 * The WhatsApp rule matches PHONE_RE in Contact.vue exactly: 10 digits opening
 * 6-9, so "+91 98765 43210" and "9876543210" both pass here just as they both
 * pass there.
 */
class StoreLeadRequest extends ApiFormRequest
{
    protected string $failureMessage = 'Check the highlighted fields and send again';

    protected bool $withFieldErrors = true;

    /**
     * Normalise before the rules run, so the digit rule sees what the seller
     * meant rather than how they typed it — and so the stored number is one
     * shape whatever was pasted in.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'whatsapp' => self::normalisePhone((string) $this->input('whatsapp', '')),
            'email' => strtolower(trim((string) $this->input('email', ''))),
        ]);
    }

    /**
     * Strip formatting and any country/trunk prefix from an Indian mobile.
     *
     * Returns digits, not a verdict: the `regex` rule below decides. Blanking an
     * unusable value here would make it fail `required` instead, so a mistyped
     * number and an empty field would come back with the same message — and
     * "WhatsApp number is needed" is the wrong thing to tell somebody who just
     * typed one.
     *
     * MIRRORED IN JS. resources/js/marketing/lib/phone.js does exactly this, and
     * the two must agree: a number the page accepts and this rejects is the
     * worst kind of form bug, because the seller has already been told it was
     * fine. Change one, change the other — the reasoning is written out there.
     */
    private static function normalisePhone(string $input): string
    {
        $digits = preg_replace('/\D/', '', $input);

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return substr($digits, 2);
        }
        if (strlen($digits) === 13 && str_starts_with($digits, '091')) {
            return substr($digits, 3);
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return substr($digits, 1);
        }

        return $digits;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'business' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'whatsapp' => ['required', 'string', 'regex:/^[6-9]\d{9}$/'],
            'email' => ['required', 'string', 'max:255', 'regex:/^[^\s@]+@[^\s@]+\.[^\s@]+$/'],
            'message' => ['required', 'string', 'max:5000'],
            'marketplaces' => ['nullable', 'array'],
            'marketplaces.*' => ['string', 'max:64'],
            'volume' => ['nullable', 'string', 'max:64'],
            'consent' => ['accepted'],
            /* The honeypot. A real browser never fills it — it is visually
               hidden, carries autocomplete="off" and tabindex="-1", and has no
               label a person can click. Form-spam bots fill every input they
               find, so an empty string is the only value that passes. */
            'company_website' => ['nullable', 'string', 'max:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Your name is needed.',
            'business.required' => 'Business name is needed.',
            'city.required' => 'City is needed.',
            'whatsapp.required' => 'WhatsApp number is needed.',
            'whatsapp.regex' => 'That does not look like a 10-digit Indian mobile number.',
            'email.required' => 'Email is needed.',
            'email.regex' => 'That email address looks incomplete.',
            'message.required' => 'Tell us what you want sorted.',
            'consent.accepted' => 'Please agree before sending.',
            'company_website.max' => 'That did not send. Try once more.',
        ];
    }
}

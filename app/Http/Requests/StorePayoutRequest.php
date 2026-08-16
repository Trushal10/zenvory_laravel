<?php

namespace App\Http\Requests;

/**
 * POST /payments/payouts — log a bank credit.
 *
 * One sentence per field, as the other money endpoints throw, so
 * $failureMessage is empty and the first failing rule's own message goes out.
 */
class StorePayoutRequest extends ApiFormRequest
{
    protected string $failureMessage = '';

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0'],
            // The client's DateField speaks YYYY-MM-DD and the column is a DATE;
            // anything else would silently land as 0000-00-00 under a loose mode.
            'credited_on' => ['required', 'date_format:Y-m-d'],
            'marketplace' => ['nullable', 'string', 'max:32'],
            // 128 is the column width — STRICT_TRANS_TABLES turns an overlong
            // UTR into ER_DATA_TOO_LONG (1406) rather than a validation error.
            'reference' => ['nullable', 'string', 'max:128'],
            'notes' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'Payout amount must be greater than zero',
            'amount.numeric' => 'Payout amount must be greater than zero',
            'amount.gt' => 'Payout amount must be greater than zero',
            'credited_on.required' => 'Credited-on date is required',
            'credited_on.date_format' => 'Credited-on must be a date like 2026-08-16',
            'reference.max' => 'Reference is too long (128 characters max)',
            'marketplace.max' => 'Marketplace name is too long',
        ];
    }

    /**
     * The Modal sends '' for a field the seller left alone. Blank-to-null first,
     * so an empty date answers "Credited-on date is required" rather than the
     * format sentence, and an empty UTR reaches the insert as NULL instead of ''.
     */
    protected function prepareForValidation(): void
    {
        $blanks = [];

        foreach (['credited_on', 'marketplace', 'reference', 'notes'] as $field) {
            $value = $this->input($field);
            if (is_string($value) && trim($value) === '') {
                $blanks[$field] = null;
            }
        }

        if ($blanks) {
            $this->merge($blanks);
        }
    }
}

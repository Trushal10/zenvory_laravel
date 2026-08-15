<?php

namespace App\Http\Requests;

/**
 * POST /claims.
 *
 * This endpoint threw a different sentence per field, so $failureMessage is
 * empty and the first failing rule's own message goes out instead.
 */
class StoreClaimRequest extends ApiFormRequest
{
    protected string $failureMessage = '';

    private const TYPES = ['missing_return', 'damaged', 'wrong_item', 'lost_in_transit', 'payment_mismatch', 'other'];

    public function rules(): array
    {
        return [
            'type' => ['required', 'in:' . implode(',', self::TYPES)],
            'amount' => ['required', 'numeric', 'gt:0'],
        ];
    }

    public function messages(): array
    {
        $types = implode(', ', self::TYPES);

        return [
            'type.required' => "Type must be one of: {$types}",
            'type.in' => "Type must be one of: {$types}",
            'amount.required' => 'Amount must be greater than zero',
            'amount.numeric' => 'Amount must be greater than zero',
            'amount.gt' => 'Amount must be greater than zero',
        ];
    }
}

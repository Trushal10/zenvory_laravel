<?php

namespace App\Http\Requests;

/**
 * POST /mapping/{id}/accept.
 *
 * Only the product matters here — everything else about the accept (who, when,
 * how many orders it back-filled) is decided by the server. $failureMessage is
 * empty so the sentence below goes out as-is, the way the other single-purpose
 * endpoints answer.
 */
class AcceptMappingRequest extends ApiFormRequest
{
    protected string $failureMessage = '';

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'string', 'max:64'],
        ];
    }

    public function messages(): array
    {
        return [
            'product_id.required' => 'Pick the internal SKU this marketplace SKU belongs to',
            'product_id.string' => 'Pick the internal SKU this marketplace SKU belongs to',
            'product_id.max' => 'Pick the internal SKU this marketplace SKU belongs to',
        ];
    }
}

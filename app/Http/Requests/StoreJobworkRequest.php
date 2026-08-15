<?php

namespace App\Http\Requests;

/** POST /jobworks — one sentence per field, as the original threw. */
class StoreJobworkRequest extends ApiFormRequest
{
    protected string $failureMessage = '';

    public function rules(): array
    {
        return [
            'vendor' => ['required', 'string', 'filled'],
            'qty_sent' => ['required', 'numeric', 'gte:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'vendor.required' => 'Vendor name is required',
            'vendor.filled' => 'Vendor name is required',
            'vendor.string' => 'Vendor name is required',
            'qty_sent.required' => 'Quantity sent must be at least 1',
            'qty_sent.numeric' => 'Quantity sent must be at least 1',
            'qty_sent.gte' => 'Quantity sent must be at least 1',
        ];
    }

    /** Trim first, so "   " fails `filled` exactly as `!b.vendor?.trim()` did. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('vendor'))) {
            $this->merge(['vendor' => trim($this->input('vendor'))]);
        }
    }
}

<?php

namespace App\Http\Requests;

/**
 * POST /catalogs/{id}/variants.
 *
 * product_id is only shape-checked here; that it belongs to THIS workspace is a
 * lookup the controller does, because the request has no business reading the
 * session's workspace id out of the attribute bag.
 */
class StoreVariantRequest extends ApiFormRequest
{
    protected string $failureMessage = '';

    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'filled', 'max:128'],
            'product_id' => ['nullable', 'string', 'max:64'],
            'size' => ['nullable', 'string', 'max:64'],
            'colour' => ['nullable', 'string', 'max:64'],
            'price' => ['nullable', 'numeric', 'gte:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'sku.required' => 'Variant SKU is required',
            'sku.filled' => 'Variant SKU is required',
            'sku.string' => 'Variant SKU is required',
            'sku.max' => 'Variant SKU is too long (128 characters max)',
            'size.max' => 'Size is too long (64 characters max)',
            'colour.max' => 'Colour is too long (64 characters max)',
            'price.numeric' => 'Price must be a number',
            'price.gte' => 'Price cannot be negative',
        ];
    }

    /** Trim first, so a SKU of "   " fails `filled` instead of landing in a unique key. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('sku'))) {
            $this->merge(['sku' => trim($this->input('sku'))]);
        }
    }
}

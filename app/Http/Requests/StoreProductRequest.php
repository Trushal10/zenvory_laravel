<?php

namespace App\Http\Requests;

/** POST /products. */
class StoreProductRequest extends ApiFormRequest
{
    protected string $failureMessage = 'SKU and product name are required';

    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'filled'],
            'name' => ['required', 'string', 'filled'],
        ];
    }

    /** Trim first, so a value of "   " fails `filled` exactly as `!b.sku?.trim()` did. */
    protected function prepareForValidation(): void
    {
        $patch = [];
        foreach (['sku', 'name'] as $key) {
            if (is_string($this->input($key))) {
                $patch[$key] = trim($this->input($key));
            }
        }
        if ($patch) {
            $this->merge($patch);
        }
    }
}

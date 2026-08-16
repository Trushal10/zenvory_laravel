<?php

namespace App\Http\Requests;

/**
 * POST /catalogs.
 *
 * One sentence per field, as the rest of the module's endpoints throw, so
 * $failureMessage is empty and the first failing rule's own message goes out.
 *
 * catalog_ref uniqueness is NOT checked here: it is a 409 (the row exists and
 * the seller has to reconcile with it), not a 422, so the controller owns it.
 */
class StoreCatalogRequest extends ApiFormRequest
{
    protected string $failureMessage = '';

    private const STATUSES = ['active', 'draft', 'archived'];

    /** The slugs config/zenvory.php lists — the same set the setup wizard ticks. */
    private function channels(): array
    {
        return array_column(config('zenvory.marketplaces'), 'slug');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'filled', 'max:512'],
            'catalog_ref' => ['nullable', 'string', 'max:128'],
            'channel_code' => ['nullable', 'in:' . implode(',', $this->channels())],
            'status' => ['nullable', 'in:' . implode(',', self::STATUSES)],
            'description' => ['nullable', 'string'],
            'image_count' => ['nullable', 'integer', 'gte:0'],
            'price' => ['nullable', 'numeric', 'gte:0'],
        ];
    }

    public function messages(): array
    {
        $channels = implode(', ', $this->channels());
        $statuses = implode(', ', self::STATUSES);

        return [
            'name.required' => 'Catalog name is required',
            'name.filled' => 'Catalog name is required',
            'name.string' => 'Catalog name is required',
            'name.max' => 'Catalog name is too long (512 characters max)',
            'catalog_ref.max' => 'Catalog reference is too long (128 characters max)',
            'channel_code.in' => "Channel must be one of: {$channels}",
            'status.in' => "Status must be one of: {$statuses}",
            'image_count.integer' => 'Image count must be a whole number',
            'image_count.gte' => 'Image count cannot be negative',
            'price.numeric' => 'Price must be a number',
            'price.gte' => 'Price cannot be negative',
        ];
    }

    /** Trim first, so a name of "   " fails `filled` rather than reaching the insert. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }
}

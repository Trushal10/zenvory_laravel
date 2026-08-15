<?php

namespace App\Http\Requests;

use App\Exceptions\ApiError;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for Zenvory's form requests.
 *
 * Laravel's default failure path answers 422 with
 * `{ message, errors: { field: [msg, …] } }`. The Vue client — like the React
 * one before it — reads `error` for the toast text and treats `errors` as a flat
 * `{ field: message }` map for inline form errors, and every one of these
 * endpoints answered with a single combined sentence rather than a per-field
 * list.
 *
 * Overriding failedValidation to raise an ApiError keeps validation declarative
 * (rules(), authorize(), the whole FormRequest machinery) while leaving the
 * response bytes exactly as they were.
 *
 * Subclasses set $failureMessage to the sentence the endpoint used to throw;
 * where a subclass wants the field map too, it sets $withFieldErrors.
 */
abstract class ApiFormRequest extends FormRequest
{
    /**
     * The single sentence this endpoint answers with when validation fails.
     * Leave it empty to answer with the first failing rule's own message
     * instead — for the endpoints that threw a different sentence per field.
     */
    protected string $failureMessage = 'Check the highlighted fields and try again';

    /** Include a flat { field: firstMessage } map alongside the sentence. */
    protected bool $withFieldErrors = false;

    /** The status the endpoint answered with. 422 everywhere here. */
    protected int $failureStatus = 422;

    public function authorize(): bool
    {
        return true; // permissions are enforced by the `perm` middleware
    }

    protected function failedValidation(Validator $validator): void
    {
        $fields = null;

        if ($this->withFieldErrors) {
            $fields = [];
            foreach ($validator->errors()->messages() as $field => $messages) {
                $fields[$field] = $messages[0] ?? 'Invalid value';
            }
        }

        $message = $this->failureMessage !== ''
            ? $this->failureMessage
            : (string) $validator->errors()->first();

        throw new ApiError($this->failureStatus, $message, null, null, $fields);
    }
}

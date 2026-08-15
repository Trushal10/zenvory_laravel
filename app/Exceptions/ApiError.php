<?php

namespace App\Exceptions;

use Exception;

/**
 * Port of the Express build's middleware/errors.js ApiError.
 *
 * `code` is an optional machine-readable tag (for example "SETUP_REQUIRED") so
 * the client can branch on the code rather than string-matching messages. It is
 * omitted from the JSON body when unset, leaving the existing error shapes
 * exactly as they were: { error, details?, code? }.
 *
 * `errors` carries a { field: message } map for the forms that render errors
 * inline (the business-setup wizard).
 */
class ApiError extends Exception
{
    public int $status;

    public $details;

    public ?string $errorCode;

    public ?array $fieldErrors;

    public function __construct(
        int $status,
        string $message,
        $details = null,
        ?string $code = null,
        ?array $fieldErrors = null
    ) {
        parent::__construct($message);
        $this->status = $status;
        $this->details = $details;
        $this->errorCode = $code;
        $this->fieldErrors = $fieldErrors;
    }

    /** The JSON body, with unset keys dropped so responses stay byte-identical. */
    public function toBody(): array
    {
        $body = ['error' => $this->getMessage()];

        if ($this->details !== null) {
            $body['details'] = $this->details;
        }
        if ($this->errorCode !== null) {
            $body['code'] = $this->errorCode;
        }
        if ($this->fieldErrors !== null) {
            $body['errors'] = $this->fieldErrors;
        }

        return $body;
    }
}

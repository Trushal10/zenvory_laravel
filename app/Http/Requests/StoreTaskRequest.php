<?php

namespace App\Http\Requests;

/**
 * POST /tasks — one sentence per field, as the other create endpoints answer.
 *
 * The board posts its whole form every time, so an untouched field arrives as
 * '' rather than absent; prepareForValidation folds those into the NULLs the
 * columns actually hold, which is also what makes `filled` catch a title of
 * nothing but spaces.
 */
class StoreTaskRequest extends ApiFormRequest
{
    protected string $failureMessage = '';

    private const PRIORITIES = ['low', 'normal', 'high'];

    private const STATUSES = ['todo', 'doing', 'done', 'cancelled'];

    /** Blank-able text the board can clear; title is not one of them. */
    private const NULLABLE = ['notes', 'assignee_id', 'due_date'];

    public function rules(): array
    {
        return [
            // 512 is the column width — anything longer is ER_DATA_TOO_LONG, and
            // a 1406 is a worse answer than a sentence saying so.
            'title' => ['required', 'string', 'filled', 'max:512'],
            'notes' => ['nullable', 'string'],
            'assignee_id' => ['nullable', 'string'],
            'priority' => ['sometimes', 'in:' . implode(',', self::PRIORITIES)],
            'status' => ['sometimes', 'in:' . implode(',', self::STATUSES)],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Give the task a title',
            'title.filled' => 'Give the task a title',
            'title.string' => 'Give the task a title',
            'title.max' => 'That title is too long — keep it under 512 characters',
            'priority.in' => 'Priority must be one of: ' . implode(', ', self::PRIORITIES),
            'status.in' => 'Status must be one of: ' . implode(', ', self::STATUSES),
            'due_date.date_format' => 'Due date must be a date, as YYYY-MM-DD',
        ];
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if (is_string($this->input('title'))) {
            $merge['title'] = trim($this->input('title'));
        }

        foreach (self::NULLABLE as $key) {
            if (!$this->has($key)) {
                continue;
            }
            $value = $this->input($key);
            $merge[$key] = (is_string($value) && trim($value) === '') ? null : (is_string($value) ? trim($value) : $value);
        }

        if ($merge) {
            $this->merge($merge);
        }
    }
}

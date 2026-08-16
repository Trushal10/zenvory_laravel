<?php

namespace App\Http\Requests;

/**
 * PATCH /tasks/:id.
 *
 * Every rule is `sometimes`, because the controller writes only the columns the
 * request actually carried — validated() is what tells it which those are. That
 * distinction matters here in a way it does not on the older modules: a task can
 * be UNassigned and a due date can be taken off, so `assignee_id: null` has to
 * survive validation as a present-and-null key rather than being read as
 * "field omitted".
 */
class UpdateTaskRequest extends ApiFormRequest
{
    protected string $failureMessage = '';

    private const PRIORITIES = ['low', 'normal', 'high'];

    private const STATUSES = ['todo', 'doing', 'done', 'cancelled'];

    /** Blank-able text the board can clear; title is not one of them. */
    private const NULLABLE = ['notes', 'assignee_id', 'due_date'];

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'filled', 'max:512'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'assignee_id' => ['sometimes', 'nullable', 'string'],
            'priority' => ['sometimes', 'in:' . implode(',', self::PRIORITIES)],
            'status' => ['sometimes', 'in:' . implode(',', self::STATUSES)],
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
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

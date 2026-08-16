<?php

namespace App\Http\Requests;

/**
 * POST /ai/ask.
 *
 * The question is trimmed before validation, so "   " is an empty question
 * rather than a present one — Laravel's `required` counts whitespace as a
 * value, and a blank prompt must answer 422 the same way a missing one does.
 *
 * $failureMessage is empty because the length rule needs its own sentence.
 */
class AskAiRequest extends ApiFormRequest
{
    protected string $failureMessage = '';

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('question'))) {
            $this->merge(['question' => trim($this->input('question'))]);
        }
    }

    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'max:4000'],
            'thread_id' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function messages(): array
    {
        return [
            'question.required' => 'Ask a question first',
            'question.string' => 'Ask a question first',
            'question.max' => 'Keep the question under 4000 characters',
            'thread_id.string' => 'Conversation not found',
            'thread_id.max' => 'Conversation not found',
        ];
    }
}

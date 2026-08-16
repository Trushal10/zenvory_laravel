<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One card on the board.
 *
 * The resource is fed the stdClass rows the raw queries return (after Num has
 * typed them), not Eloquent models — so every key it reads has to be in the
 * SELECT list. TaskController keeps a single SELECT constant for exactly that
 * reason: a task looks the same coming back from the list, from a create and
 * from a patch, which is what lets the Vue board drop the response straight into
 * the column it is already rendering.
 *
 * `overdue` ships as 0/1 like every other flag in this API (products.auto_created,
 * alerts.read) rather than as a JSON boolean.
 */
class TaskResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'notes' => $this->notes,
            'priority' => $this->priority,
            'status' => $this->status,
            'due_date' => $this->due_date,
            'assignee_id' => $this->assignee_id,
            'assignee_name' => $this->assignee_name,
            'assignee_email' => $this->assignee_email,
            'created_by' => $this->created_by,
            'source_alert_id' => $this->source_alert_id,
            'completed_at' => $this->completed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'overdue' => (int) ($this->overdue ?? 0),
        ];
    }
}

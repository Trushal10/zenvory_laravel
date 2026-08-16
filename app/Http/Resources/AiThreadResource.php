<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One conversation, as the sidebar renders it.
 *
 * `message_count` is only present on the list query (which counts them in a
 * subselect), so it is read off the raw row rather than through the resource's
 * property proxy — a missing column must come back null, not warn.
 */
class AiThreadResource extends JsonResource
{
    public function toArray($request): array
    {
        $row = $this->resource;

        return [
            'id' => $row->id,
            'title' => $row->title,
            'created_by' => $row->created_by,
            'message_count' => isset($row->message_count) ? (int) $row->message_count : null,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ];
    }
}

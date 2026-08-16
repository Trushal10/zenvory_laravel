<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One turn of a conversation.
 *
 * The stored snapshot is decoded here so "What it sees" receives real JSON to
 * pretty-print rather than a string the client would have to parse itself. A
 * row that never carried one (every user turn) sends null, and a snapshot that
 * somehow fails to decode also sends null rather than leaking a raw blob the
 * client cannot render.
 */
class AiMessageResource extends JsonResource
{
    public function toArray($request): array
    {
        $row = $this->resource;

        $snapshot = null;
        if (!empty($row->snapshot)) {
            $decoded = json_decode((string) $row->snapshot, true);
            $snapshot = is_array($decoded) ? $decoded : null;
        }

        return [
            'id' => $row->id,
            'thread_id' => $row->thread_id,
            'role' => $row->role,
            'content' => $row->content,
            'snapshot' => $snapshot,
            'created_at' => $row->created_at,
        ];
    }
}

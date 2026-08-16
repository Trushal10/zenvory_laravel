<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One turn in an AI manager conversation.
 *
 * `snapshot` is the exact data the answer was grounded in, stored as JSON on
 * the assistant turn only. It is the audit trail: the client renders it
 * verbatim under "What it sees", so an answer can always be checked against the
 * numbers that produced it. Cast to an array here so anything reading a message
 * through Eloquent gets the same structure the API hands the client.
 */
class AiMessage extends ZenvoryModel
{
    protected $table = 'ai_messages';

    protected $casts = [
        'snapshot' => 'array',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'workspace_id');
    }

    public function thread(): BelongsTo
    {
        return $this->belongsTo(AiThread::class, 'thread_id');
    }
}

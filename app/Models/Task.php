<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A follow-up the workspace runs on.
 *
 * assignee_id, created_by and source_alert_id all hold ids from other tables but
 * none of them is a foreign key (see database/schema/zenvory_modules.sql): a
 * task outlives the member who raised it and the alert that spawned it, so every
 * relation below is allowed to resolve to null and the read queries LEFT JOIN.
 */
class Task extends ZenvoryModel
{
    protected $table = 'tasks';

    /**
     * Nothing numeric to cast — a task carries no money and no counts; the only
     * number the API sends is `overdue`, which is derived by the list query and
     * cast through Num.
     *
     * due_date, completed_at and the timestamps are deliberately left as the
     * plain 'YYYY-MM-DD' / 'YYYY-MM-DD HH:MM:SS' strings the raw queries return.
     * Casting them to dates would serialise as ISO-8601 with an offset, and no
     * other endpoint in this app does that — the client parses the flat form.
     */
    protected $casts = [];

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(Alert::class, 'source_alert_id');
    }
}

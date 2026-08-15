<?php

namespace App\Services;

use App\Support\Helpers;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Alert creation and the unread badge. Port of services/alerts.js.
 */
class AlertService
{
    /**
     * Insert an alert once per dedupe_key.
     * Returns true when a new alert was written, false when uq_alerts_ws_dedupe
     * swallowed it as a duplicate.
     */
    public static function raise(string $wsId, array $a): bool
    {
        try {
            DB::insert(
                'INSERT INTO alerts (id, workspace_id, type, severity, title, body, entity_kind, entity_id, dedupe_key)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    Helpers::uid('alr'),
                    $wsId,
                    $a['type'],
                    $a['severity'] ?? 'warn',
                    $a['title'],
                    $a['body'] ?? null,
                    $a['entityKind'] ?? null,
                    $a['entityId'] ?? null,
                    $a['dedupeKey'] ?? Helpers::uid('dk'),
                ]
            );

            return true;
        } catch (QueryException $e) {
            /* Only a uq_alerts_ws_dedupe collision means "already alerted".
               The same INSERT can also fail with ER_DATA_TOO_LONG (title is
               VARCHAR(255) and the importer interpolates CSV values into it),
               and swallowing that would make the alert vanish while the caller
               was told it had been deduped. Anything that is not a duplicate
               key surfaces. MySQL error 1062 = ER_DUP_ENTRY. */
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return false;
            }
            throw $e;
        }
    }

    /** Unread alert count for the bell in the top bar. */
    public static function unreadCount(string $wsId): int
    {
        // `read` is a MySQL reserved word — the column keeps its name, so it must be backticked.
        $row = DB::selectOne('SELECT COUNT(*) AS n FROM alerts WHERE workspace_id = ? AND `read` = 0', [$wsId]);

        return (int) ($row->n ?? 0);
    }
}

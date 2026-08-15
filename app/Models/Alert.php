<?php

namespace App\Models;

/**
 * A reconciliation or event alert.
 *
 * NOTE: `read` is a reserved word in MySQL. The column keeps its name so the
 * JSON responses are unchanged; Eloquent quotes identifiers for us, but every
 * hand-written query that touches it must backtick it — see AlertService,
 * AlertController and DashboardController.
 */
class Alert extends ZenvoryModel
{
    protected $table = 'alerts';

    protected $casts = [
        'read' => 'integer',
    ];
}

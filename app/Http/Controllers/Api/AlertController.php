<?php

namespace App\Http\Controllers\Api;

use App\Services\AlertService;
use App\Services\ReconcileService;
use App\Support\Helpers;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Alerts and the on-demand reconciliation scan. Port of routes/alerts.js.
 *
 * `read` is a MySQL reserved word; every reference below is backticked.
 */
class AlertController extends ApiController
{
    /* GET /alerts */
    public function index(Request $request)
    {
        ['page' => $page, 'limit' => $limit, 'offset' => $offset] =
            Helpers::listParams($request, 'created_at', 100);

        $where = 'WHERE workspace_id = ?';
        $args = [$this->wsId($request)];

        if ($request->query('unread') === '1') {
            $where .= ' AND `read` = 0';
        }
        if ($request->query('type')) {
            $where .= ' AND type = ?';
            $args[] = $request->query('type');
        }

        $severity = $request->query('severity');
        if ($severity && in_array($severity, ['info', 'warn', 'critical'], true)) {
            $where .= ' AND severity = ?';
            $args[] = $severity;
        }

        $total = (int) DB::selectOne("SELECT COUNT(*) AS n FROM alerts {$where}", $args)->n;

        $rows = Num::rows(DB::select(
            "SELECT * FROM alerts {$where} ORDER BY created_at DESC LIMIT ? OFFSET ?",
            [...$args, $limit, $offset]
        ), 'alerts');

        return response()->json([
            'items' => $rows,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'unread' => AlertService::unreadCount($this->wsId($request)),
        ]);
    }

    /* POST /alerts/read — mark one or all read */
    public function markRead(Request $request)
    {
        $id = $request->input('id');

        if ($id) {
            DB::update('UPDATE alerts SET `read` = 1 WHERE id = ? AND workspace_id = ?', [$id, $this->wsId($request)]);
        } else {
            DB::update('UPDATE alerts SET `read` = 1 WHERE workspace_id = ?', [$this->wsId($request)]);
        }

        return response()->json(['unread' => AlertService::unreadCount($this->wsId($request))]);
    }

    /* POST /alerts/scan — run reconciliation on demand */
    public function scan(Request $request)
    {
        $results = ReconcileService::run($this->workspace($request));

        return response()->json([
            'results' => $results,
            'unread' => AlertService::unreadCount($this->wsId($request)),
        ]);
    }
}

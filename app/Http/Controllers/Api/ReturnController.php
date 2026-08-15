<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiError;
use App\Services\StockService;
use App\Support\Helpers;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Returns and RTO. Port of routes/returns.js.
 */
class ReturnController extends ApiController
{
    private const STATUSES = ['in_transit', 'received', 'missing', 'disputed', 'resolved'];

    private const SORTS = ['initiated_date', 'expected_date', 'received_date', 'sub_order_id', 'status', 'created_at'];

    private function buildFilter(Request $request): array
    {
        $q = Helpers::listParams($request)['q'];

        $where = 'WHERE r.workspace_id = ?';
        $args = [$this->wsId($request)];

        $status = $request->query('status');
        if ($status && in_array($status, self::STATUSES, true)) {
            $where .= ' AND r.status = ?';
            $args[] = $status;
        }

        $type = $request->query('type');
        if ($type && in_array($type, ['customer', 'rto', 'courier'], true)) {
            $where .= ' AND r.return_type = ?';
            $args[] = $type;
        }

        if ($request->query('matched') === '0') {
            $where .= ' AND r.matched = 0';
        }
        if ($request->query('from')) {
            $where .= ' AND r.initiated_date >= ?';
            $args[] = $request->query('from');
        }
        if ($request->query('to')) {
            $where .= ' AND r.initiated_date <= ?';
            $args[] = $request->query('to');
        }

        // sub_order_id / sku are utf8mb4_bin; SQLite's LIKE was case-insensitive
        // for ASCII, so the search predicate asks for _unicode_ci.
        if ($q !== '') {
            $where .= ' AND (r.sub_order_id COLLATE utf8mb4_unicode_ci LIKE ? OR r.sku COLLATE utf8mb4_unicode_ci LIKE ? OR r.awb LIKE ? OR r.reason LIKE ?)';
            array_push($args, "%{$q}%", "%{$q}%", "%{$q}%", "%{$q}%");
        }

        return [$where, $args];
    }

    /* GET /returns */
    public function index(Request $request)
    {
        ['page' => $page, 'limit' => $limit, 'offset' => $offset, 'sort' => $sort, 'dir' => $dir] =
            Helpers::listParams($request, 'initiated_date');

        [$where, $args] = $this->buildFilter($request);
        $sortCol = in_array($sort, self::SORTS, true) ? $sort : 'initiated_date';

        $total = (int) DB::selectOne("SELECT COUNT(*) AS n FROM returns r {$where}", $args)->n;

        $statusCounts = [];
        foreach (DB::select("SELECT r.status, COUNT(*) AS n FROM returns r {$where} GROUP BY r.status", $args) as $s) {
            $statusCounts[$s->status] = (int) $s->n;
        }

        $rows = Num::rows(DB::select(
            "SELECT r.*, o.product_name, o.selling_price,
               DATEDIFF(CURDATE(), COALESCE(r.expected_date, r.initiated_date)) AS days_over
             FROM returns r LEFT JOIN orders o ON o.id = r.order_id
             {$where} ORDER BY r.{$sortCol} {$dir}, r.created_at DESC LIMIT ? OFFSET ?",
            [...$args, $limit, $offset]
        ), 'returns');

        return response()->json([
            'items' => $rows,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'statusCounts' => (object) $statusCounts,
        ]);
    }

    /* GET /returns/patterns — SKUs with the highest return rates (last 60 days) */
    public function patterns(Request $request)
    {
        $rows = DB::select(
            "SELECT o.sku, MAX(o.product_name) AS name, COUNT(*) AS orders,
                SUM(CASE WHEN o.status IN ('return','rto') THEN 1 ELSE 0 END) AS returned,
                -- The handler keeps only the first 4 reasons, so ask the server for
                -- exactly those. A bare GROUP_CONCAT is silently truncated at
                -- group_concat_max_len (1024 here) — a warning, not an error — which
                -- could cut the last reason mid-string. SQLite's group_concat() had no
                -- such ceiling, so capping at 4 restores the visible behaviour.
                SUBSTRING_INDEX(GROUP_CONCAT(DISTINCT r.reason), ',', 4) AS reasons
             FROM orders o LEFT JOIN returns r ON r.order_id = o.id
             WHERE o.workspace_id = ? AND o.order_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY) AND o.status != 'cancelled'
             GROUP BY o.sku HAVING orders >= 3 AND returned > 0
             ORDER BY (returned * 1.0 / orders) DESC LIMIT 15",
            [$this->wsId($request)]
        );

        $items = array_map(static function ($x) {
            $orders = (int) $x->orders;
            $returned = (int) $x->returned;

            $reasons = array_values(array_filter(
                explode(',', (string) ($x->reasons ?? '')),
                static fn ($s) => $s !== ''
            ));

            return [
                'sku' => $x->sku,
                'name' => $x->name,
                'orders' => $orders,
                'returned' => $returned,
                'reasons' => array_slice($reasons, 0, 4),
                'return_rate' => round(($returned / $orders) * 1000) / 10,
            ];
        }, $rows);

        return response()->json(['items' => $items]);
    }

    /* GET /returns/export */
    public function export(Request $request)
    {
        [$where, $args] = $this->buildFilter($request);
        $rows = DB::select("SELECT r.* FROM returns r {$where} ORDER BY r.initiated_date DESC LIMIT 20000", $args);

        return Helpers::sendCSV('returns.csv', Helpers::toCSV($rows, [
            ['key' => 'sub_order_id', 'label' => 'Sub-order ID'],
            ['key' => 'return_type', 'label' => 'Type'],
            ['key' => 'sku', 'label' => 'SKU'],
            ['key' => 'qty', 'label' => 'Qty'],
            ['key' => 'reason', 'label' => 'Reason'],
            ['key' => 'awb', 'label' => 'AWB'],
            ['key' => 'initiated_date', 'label' => 'Initiated'],
            ['key' => 'expected_date', 'label' => 'Expected'],
            ['key' => 'received_date', 'label' => 'Received'],
            ['key' => 'status', 'label' => 'Status'],
            ['label' => 'Restocked', 'get' => static fn ($x) => $x->restocked ? 'yes' : 'no'],
        ]));
    }

    /* POST /returns/:id/receive — mark received, optionally restock */
    public function receive(Request $request, string $id)
    {
        $ret = DB::selectOne('SELECT * FROM returns WHERE id = ? AND workspace_id = ?', [$id, $this->wsId($request)]);
        if (!$ret) {
            throw new ApiError(404, 'Return not found');
        }
        if ($ret->status === 'received' || $ret->status === 'resolved') {
            throw new ApiError(409, 'Already marked received');
        }

        // Both default to true — only an explicit `false` turns them off.
        $conditionOk = $request->input('condition_ok') !== false;
        $restock = $conditionOk && $request->input('restock') !== false;

        $order = $ret->order_id ? DB::selectOne('SELECT * FROM orders WHERE id = ?', [$ret->order_id]) : null;

        DB::update(
            "UPDATE returns SET status = 'received', received_date = ?, condition_ok = ?, restocked = ?, updated_at = ? WHERE id = ?",
            [
                $request->input('received_date') ?: substr(Helpers::now(), 0, 10),
                $conditionOk ? 1 : 0,
                $restock ? 1 : 0,
                Helpers::now(),
                $ret->id,
            ]
        );

        if ($restock && $order && $order->product_id) {
            StockService::move($this->wsId($request), $order->product_id, 'return_in', (int) ($ret->qty ?: $order->qty), [
                'ref' => $ret->sub_order_id,
                'note' => 'Return received in good condition',
                'userId' => $this->user($request)->id,
            ]);
        }

        return response()->json([
            'item' => Num::row(DB::selectOne('SELECT * FROM returns WHERE id = ?', [$ret->id]), 'returns'),
        ]);
    }

    /* POST /returns/:id/dispute — bad condition / wrong item received */
    public function dispute(Request $request, string $id)
    {
        $ret = DB::selectOne('SELECT * FROM returns WHERE id = ? AND workspace_id = ?', [$id, $this->wsId($request)]);
        if (!$ret) {
            throw new ApiError(404, 'Return not found');
        }

        DB::update(
            "UPDATE returns SET status = 'disputed', condition_ok = 0, updated_at = ? WHERE id = ?",
            [Helpers::now(), $ret->id]
        );

        return response()->json([
            'item' => Num::row(DB::selectOne('SELECT * FROM returns WHERE id = ?', [$ret->id]), 'returns'),
        ]);
    }

    /* POST /returns/:id/claim — create a claim from this return */
    public function claim(Request $request, string $id)
    {
        $ret = DB::selectOne('SELECT * FROM returns WHERE id = ? AND workspace_id = ?', [$id, $this->wsId($request)]);
        if (!$ret) {
            throw new ApiError(404, 'Return not found');
        }
        if ($ret->claim_id) {
            throw new ApiError(409, 'A claim already exists for this return');
        }

        $ws = $this->workspace($request);
        $order = $ret->order_id ? DB::selectOne('SELECT * FROM orders WHERE id = ?', [$ret->order_id]) : null;

        $type = $request->input('type') ?: ($ret->status === 'disputed' ? 'wrong_item' : 'missing_return');
        $amount = ((float) $request->input('amount', 0)) ?: ((float) ($order->selling_price ?? 0)) ?: 0;

        $notes = trim((string) $request->input('notes', ''));
        $claimId = Helpers::uid('clm');

        DB::insert(
            "INSERT INTO claims (id, workspace_id, order_id, return_id, sub_order_id, type, amount, status, deadline, notes, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'draft', ?, ?, ?)",
            [
                $claimId, $ws->id, $ret->order_id, $ret->id, $ret->sub_order_id, $type, $amount,
                Helpers::addDays($ret->expected_date ?: substr(Helpers::now(), 0, 10), (int) $ws->claim_window_days),
                $notes !== '' ? $notes : null,
                $this->user($request)->id,
            ]
        );

        DB::update('UPDATE returns SET claim_id = ?, updated_at = ? WHERE id = ?', [$claimId, Helpers::now(), $ret->id]);

        return response()->json([
            'claim' => Num::row(DB::selectOne('SELECT * FROM claims WHERE id = ?', [$claimId]), 'claims'),
        ], 201);
    }
}

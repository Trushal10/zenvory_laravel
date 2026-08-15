<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiError;
use App\Services\PnlService;
use App\Support\Helpers;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Orders and the per-order money trail. Port of routes/orders.js.
 */
class OrderController extends ApiController
{
    private const SORTS = ['order_date', 'sub_order_id', 'sku', 'qty', 'selling_price', 'settlement_amount', 'status', 'created_at'];

    private const STATUSES = ['shipped', 'delivered', 'cancelled', 'return', 'rto', 'exchange'];

    private const SELECT = "
      SELECT o.*, p.cost_price, p.packaging_cost,
        (SELECT MAX(r.restocked) FROM returns r WHERE r.order_id = o.id) AS _restocked,
        (SELECT COALESCE(SUM(c.recovered),0) FROM claims c WHERE c.order_id = o.id AND c.status = 'paid') AS _claim_paid
      FROM orders o LEFT JOIN products p ON p.id = o.product_id";

    private function buildFilter(Request $request): array
    {
        $q = Helpers::listParams($request)['q'];

        $where = 'WHERE o.workspace_id = ?';
        $args = [$this->wsId($request)];

        $status = $request->query('status');
        if ($status && in_array($status, self::STATUSES, true)) {
            $where .= ' AND o.status = ?';
            $args[] = $status;
        }

        $payment = $request->query('payment');
        if ($payment && in_array($payment, ['pending', 'settled'], true)) {
            $where .= ' AND o.payment_status = ?';
            $args[] = $payment;
        }

        if ($request->query('sku')) {
            $where .= ' AND o.sku = ?';
            $args[] = $request->query('sku');
        }
        if ($request->query('from')) {
            $where .= ' AND o.order_date >= ?';
            $args[] = $request->query('from');
        }
        if ($request->query('to')) {
            $where .= ' AND o.order_date <= ?';
            $args[] = $request->query('to');
        }

        /* sub_order_id / sku are utf8mb4_bin (see the schema) so `= ?` stays
           exact, as SQLite's BINARY comparison was. SQLite's LIKE was
           case-insensitive for ASCII, so the free-text search asks for
           _unicode_ci back explicitly. */
        if ($q !== '') {
            $where .= ' AND (o.sub_order_id COLLATE utf8mb4_unicode_ci LIKE ? OR o.sku COLLATE utf8mb4_unicode_ci LIKE ? OR o.product_name LIKE ? OR o.state LIKE ?)';
            array_push($args, "%{$q}%", "%{$q}%", "%{$q}%", "%{$q}%");
        }

        return [$where, $args];
    }

    /** Attach the economics block and drop the columns that only fed it. */
    private function withEco($o, float $feeRate): array
    {
        $eco = PnlService::orderEconomics(
            $o,
            ['cost_price' => $o->cost_price, 'packaging_cost' => $o->packaging_cost],
            $o->_claim_paid,
            $feeRate
        );

        $rest = (array) $o;
        unset($rest['cost_price'], $rest['packaging_cost'], $rest['_restocked'], $rest['_claim_paid']);
        $rest['eco'] = $eco;

        return $rest;
    }

    /* GET /orders */
    public function index(Request $request)
    {
        ['page' => $page, 'limit' => $limit, 'offset' => $offset, 'sort' => $sort, 'dir' => $dir] =
            Helpers::listParams($request, 'order_date');

        [$where, $args] = $this->buildFilter($request);
        $sortCol = in_array($sort, self::SORTS, true) ? $sort : 'order_date';

        $total = (int) DB::selectOne("SELECT COUNT(*) AS n FROM orders o {$where}", $args)->n;

        $statusCounts = [];
        foreach (DB::select("SELECT o.status, COUNT(*) AS n FROM orders o {$where} GROUP BY o.status", $args) as $s) {
            $statusCounts[$s->status] = (int) $s->n;
        }

        $rows = Num::rows(DB::select(
            self::SELECT . " {$where} ORDER BY o.{$sortCol} {$dir}, o.created_at DESC LIMIT ? OFFSET ?",
            [...$args, $limit, $offset]
        ), 'orders');

        $feeRate = PnlService::workspaceFeeRate($this->wsId($request));

        return response()->json([
            'items' => array_map(fn ($o) => $this->withEco($o, $feeRate), $rows),
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            // an empty PHP array encodes as [] — the client expects an object here
            'statusCounts' => (object) $statusCounts,
        ]);
    }

    /* GET /orders/export */
    public function export(Request $request)
    {
        [$where, $args] = $this->buildFilter($request);
        $feeRate = PnlService::workspaceFeeRate($this->wsId($request));

        $rows = array_map(
            fn ($o) => $this->withEco($o, $feeRate),
            Num::rows(DB::select(self::SELECT . " {$where} ORDER BY o.order_date DESC LIMIT 20000", $args), 'orders')
        );

        return Helpers::sendCSV('orders.csv', Helpers::toCSV($rows, [
            ['key' => 'sub_order_id', 'label' => 'Sub-order ID'],
            ['key' => 'order_date', 'label' => 'Order date'],
            ['key' => 'sku', 'label' => 'SKU'],
            ['key' => 'product_name', 'label' => 'Product'],
            ['key' => 'qty', 'label' => 'Qty'],
            ['key' => 'size', 'label' => 'Size'],
            ['key' => 'state', 'label' => 'State'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'selling_price', 'label' => 'Listed price'],
            ['key' => 'payment_status', 'label' => 'Payment'],
            ['key' => 'settlement_amount', 'label' => 'Settlement'],
            ['key' => 'settlement_date', 'label' => 'Settled on'],
            ['label' => 'Profit', 'get' => static fn ($o) => $o['eco']['profit']],
            ['label' => 'Profit basis', 'get' => static fn ($o) => $o['eco']['estimated'] ? 'estimated' : 'actual'],
        ]));
    }

    /* GET /orders/:id — full timeline (order → payment → returns → claims) */
    public function show(Request $request, string $id)
    {
        $row = DB::selectOne(self::SELECT . ' WHERE o.id = ? AND o.workspace_id = ?', [$id, $this->wsId($request)]);
        if (!$row) {
            throw new ApiError(404, 'Order not found');
        }

        $row = Num::row($row, 'orders');

        $returns = Num::rows(
            DB::select('SELECT * FROM returns WHERE order_id = ? ORDER BY created_at', [$row->id]),
            'returns'
        );
        $claims = Num::rows(
            DB::select('SELECT * FROM claims WHERE order_id = ? ORDER BY created_at', [$row->id]),
            'claims'
        );

        $feeRate = PnlService::workspaceFeeRate($this->wsId($request));

        return response()->json([
            'item' => $this->withEco($row, $feeRate),
            'returns' => $returns,
            'claims' => $claims,
        ]);
    }
}

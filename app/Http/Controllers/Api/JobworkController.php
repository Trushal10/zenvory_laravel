<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiError;
use App\Http\Requests\StoreJobworkRequest;
use App\Services\StockService;
use App\Support\Helpers;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Vendor-out work: stitching, dyeing, embroidery. Port of routes/jobworks.js.
 */
class JobworkController extends ApiController
{
    private const STATUSES = ['open', 'partial', 'completed', 'cancelled'];

    private function buildFilter(Request $request): array
    {
        $q = Helpers::listParams($request)['q'];

        $where = 'WHERE j.workspace_id = ?';
        $args = [$this->wsId($request)];

        $status = $request->query('status');
        if ($status && in_array($status, self::STATUSES, true)) {
            $where .= ' AND j.status = ?';
            $args[] = $status;
        }

        if ($q !== '') {
            $where .= ' AND (j.vendor LIKE ? OR j.work_type LIKE ? OR j.notes LIKE ?)';
            array_push($args, "%{$q}%", "%{$q}%", "%{$q}%");
        }

        return [$where, $args];
    }

    /* GET /jobworks */
    public function index(Request $request)
    {
        ['page' => $page, 'limit' => $limit, 'offset' => $offset, 'sort' => $sort, 'dir' => $dir] =
            Helpers::listParams($request, 'created_at');

        [$where, $args] = $this->buildFilter($request);
        $sortCol = in_array($sort, ['created_at', 'due_date', 'vendor', 'status', 'qty_sent'], true) ? $sort : 'created_at';

        $total = (int) DB::selectOne("SELECT COUNT(*) AS n FROM jobworks j {$where}", $args)->n;

        $statusCounts = [];
        foreach (DB::select("SELECT j.status, COUNT(*) AS n FROM jobworks j {$where} GROUP BY j.status", $args) as $s) {
            $statusCounts[$s->status] = (int) $s->n;
        }

        $rows = Num::rows(DB::select(
            "SELECT j.*, p.sku, p.name AS product_name FROM jobworks j LEFT JOIN products p ON p.id = j.product_id
             {$where} ORDER BY j.{$sortCol} {$dir} LIMIT ? OFFSET ?",
            [...$args, $limit, $offset]
        ), 'jobworks');

        return response()->json([
            'items' => $rows,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'statusCounts' => (object) $statusCounts,
        ]);
    }

    /* GET /jobworks/export */
    public function export(Request $request)
    {
        [$where, $args] = $this->buildFilter($request);

        $rows = Num::rows(DB::select(
            "SELECT j.*, p.sku FROM jobworks j LEFT JOIN products p ON p.id = j.product_id {$where} ORDER BY j.created_at DESC LIMIT 20000",
            $args
        ), 'jobworks');

        return Helpers::sendCSV('jobworks.csv', Helpers::toCSV($rows, [
            ['key' => 'vendor', 'label' => 'Vendor'],
            ['key' => 'work_type', 'label' => 'Work'],
            ['key' => 'sku', 'label' => 'SKU'],
            ['key' => 'qty_sent', 'label' => 'Sent'],
            ['key' => 'qty_received', 'label' => 'Received'],
            ['key' => 'rate', 'label' => 'Rate'],
            ['label' => 'Job cost', 'get' => static fn ($j) => Helpers::round2($j->rate * $j->qty_received)],
            ['key' => 'due_date', 'label' => 'Due'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'notes', 'label' => 'Notes'],
        ]));
    }

    /* POST /jobworks — send goods/material to a vendor */
    public function store(StoreJobworkRequest $request)
    {
        $b = $request->all();
        $vendor = trim((string) $b['vendor']);
        $qtySent = max(0, (int) $b['qty_sent']);

        $product = null;
        if (!empty($b['product_id'])) {
            $product = DB::selectOne(
                'SELECT * FROM products WHERE id = ? AND workspace_id = ?',
                [$b['product_id'], $this->wsId($request)]
            );
            if (!$product) {
                throw new ApiError(404, 'Product not found');
            }
        }

        $trimOrNull = static fn ($v) => (is_string($v) && trim($v) !== '') ? trim($v) : null;
        $id = Helpers::uid('job');

        DB::insert(
            'INSERT INTO jobworks (id, workspace_id, vendor, work_type, product_id, qty_sent, rate, due_date, notes, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $id, $this->wsId($request), $vendor, $trimOrNull($b['work_type'] ?? null),
                $product->id ?? null, $qtySent, Helpers::round2((float) ($b['rate'] ?? 0)),
                ($b['due_date'] ?? null) ?: null, $trimOrNull($b['notes'] ?? null),
                $this->user($request)->id,
            ]
        );

        if ($product && !empty($b['deduct_stock'])) {
            if ((int) $product->stock_qty < $qtySent) {
                throw new ApiError(409, "Only {$product->stock_qty} in stock — can't send {$qtySent}");
            }
            StockService::move($this->wsId($request), $product->id, 'jobwork_out', -$qtySent, [
                'ref' => $id,
                'note' => "Sent to {$vendor}",
                'userId' => $this->user($request)->id,
            ]);
        }

        return response()->json([
            'item' => Num::row(DB::selectOne('SELECT * FROM jobworks WHERE id = ?', [$id]), 'jobworks'),
        ], 201);
    }

    /* POST /jobworks/:id/receive — record received quantity (adds to stock) */
    public function receive(Request $request, string $id)
    {
        $j = DB::selectOne('SELECT * FROM jobworks WHERE id = ? AND workspace_id = ?', [$id, $this->wsId($request)]);
        if (!$j) {
            throw new ApiError(404, 'Job work not found');
        }
        if (in_array($j->status, ['completed', 'cancelled'], true)) {
            throw new ApiError(409, "This job is {$j->status}");
        }

        $qty = max(0, (int) $request->input('qty'));
        if ($qty === 0) {
            throw new ApiError(422, 'Received quantity must be at least 1');
        }

        $newReceived = (int) $j->qty_received + $qty;
        if ($newReceived > (int) $j->qty_sent) {
            throw new ApiError(409, "Can't receive more than sent ({$j->qty_sent})");
        }

        $status = $newReceived >= (int) $j->qty_sent ? 'completed' : 'partial';

        DB::update(
            'UPDATE jobworks SET qty_received = ?, status = ?, updated_at = ? WHERE id = ?',
            [$newReceived, $status, Helpers::now(), $j->id]
        );

        if ($j->product_id) {
            StockService::move($this->wsId($request), $j->product_id, 'jobwork_in', $qty, [
                'ref' => $j->id,
                'note' => "Received from {$j->vendor}",
                'userId' => $this->user($request)->id,
            ]);
        }

        return response()->json([
            'item' => Num::row(DB::selectOne('SELECT * FROM jobworks WHERE id = ?', [$j->id]), 'jobworks'),
        ]);
    }

    /* PATCH /jobworks/:id */
    public function update(Request $request, string $id)
    {
        $j = DB::selectOne('SELECT * FROM jobworks WHERE id = ? AND workspace_id = ?', [$id, $this->wsId($request)]);
        if (!$j) {
            throw new ApiError(404, 'Job work not found');
        }

        $b = $request->all();
        $trimOrNull = static fn ($v) => (is_string($v) && trim($v) !== '') ? trim($v) : null;

        DB::update(
            'UPDATE jobworks SET vendor = COALESCE(?, vendor), work_type = COALESCE(?, work_type),
               rate = COALESCE(?, rate), due_date = COALESCE(?, due_date), notes = COALESCE(?, notes),
               status = COALESCE(?, status), updated_at = ? WHERE id = ?',
            [
                $trimOrNull($b['vendor'] ?? null),
                $trimOrNull($b['work_type'] ?? null),
                array_key_exists('rate', $b) ? Helpers::round2((float) $b['rate']) : null,
                ($b['due_date'] ?? null) ?: null,
                $trimOrNull($b['notes'] ?? null),
                in_array($b['status'] ?? null, self::STATUSES, true) ? $b['status'] : null,
                Helpers::now(),
                $j->id,
            ]
        );

        return response()->json([
            'item' => Num::row(DB::selectOne('SELECT * FROM jobworks WHERE id = ?', [$j->id]), 'jobworks'),
        ]);
    }
}

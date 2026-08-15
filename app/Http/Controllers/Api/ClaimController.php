<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiError;
use App\Http\Requests\StoreClaimRequest;
use App\Support\Helpers;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The recovery pipeline. Port of routes/claims.js.
 *
 * The state machine is enforced here, not in the client: draft → filed →
 * approved/rejected, approved → paid. An illegal transition answers 409.
 */
class ClaimController extends ApiController
{
    private const TYPES = ['missing_return', 'damaged', 'wrong_item', 'lost_in_transit', 'payment_mismatch', 'other'];

    private const STATUSES = ['draft', 'filed', 'approved', 'rejected', 'paid'];

    private const FLOW = [
        'draft' => ['filed'],
        'filed' => ['approved', 'rejected'],
        'approved' => ['paid'],
        'rejected' => [],
        'paid' => [],
    ];

    private function buildFilter(Request $request): array
    {
        $q = Helpers::listParams($request)['q'];

        $where = 'WHERE c.workspace_id = ?';
        $args = [$this->wsId($request)];

        $status = $request->query('status');
        if ($status && in_array($status, self::STATUSES, true)) {
            $where .= ' AND c.status = ?';
            $args[] = $status;
        }

        $type = $request->query('type');
        if ($type && in_array($type, self::TYPES, true)) {
            $where .= ' AND c.type = ?';
            $args[] = $type;
        }

        if ($q !== '') {
            $where .= ' AND (c.sub_order_id LIKE ? OR c.ticket_ref LIKE ? OR c.notes LIKE ?)';
            array_push($args, "%{$q}%", "%{$q}%", "%{$q}%");
        }

        return [$where, $args];
    }

    /* GET /claims */
    public function index(Request $request)
    {
        ['page' => $page, 'limit' => $limit, 'offset' => $offset, 'sort' => $sort, 'dir' => $dir] =
            Helpers::listParams($request, 'created_at');

        [$where, $args] = $this->buildFilter($request);
        $sortCol = in_array($sort, ['created_at', 'amount', 'deadline', 'status', 'filed_at'], true) ? $sort : 'created_at';

        $total = (int) DB::selectOne("SELECT COUNT(*) AS n FROM claims c {$where}", $args)->n;

        $statusCounts = [];
        foreach (DB::select("SELECT c.status, COUNT(*) AS n FROM claims c {$where} GROUP BY c.status", $args) as $s) {
            $statusCounts[$s->status] = (int) $s->n;
        }

        $totals = DB::selectOne(
            "SELECT COALESCE(SUM(CASE WHEN c.status IN ('draft','filed','approved') THEN c.amount ELSE 0 END),0) AS at_stake,
                    COALESCE(SUM(CASE WHEN c.status = 'paid' THEN COALESCE(c.recovered, c.amount) ELSE 0 END),0) AS recovered
             FROM claims c {$where}",
            $args
        );

        $rows = Num::rows(DB::select(
            "SELECT c.*, o.sku, o.product_name FROM claims c LEFT JOIN orders o ON o.id = c.order_id
             {$where} ORDER BY c.{$sortCol} {$dir} LIMIT ? OFFSET ?",
            [...$args, $limit, $offset]
        ), 'claims');

        return response()->json([
            'items' => $rows,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'statusCounts' => (object) $statusCounts,
            'totals' => [
                'at_stake' => Helpers::round2($totals->at_stake),
                'recovered' => Helpers::round2($totals->recovered),
            ],
        ]);
    }

    /* GET /claims/export */
    public function export(Request $request)
    {
        [$where, $args] = $this->buildFilter($request);
        $rows = DB::select("SELECT c.* FROM claims c {$where} ORDER BY c.created_at DESC LIMIT 20000", $args);

        return Helpers::sendCSV('claims.csv', Helpers::toCSV($rows, [
            ['key' => 'sub_order_id', 'label' => 'Sub-order ID'],
            ['key' => 'type', 'label' => 'Type'],
            ['key' => 'amount', 'label' => 'Amount'],
            ['key' => 'recovered', 'label' => 'Recovered'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'deadline', 'label' => 'Deadline'],
            ['key' => 'filed_at', 'label' => 'Filed'],
            ['key' => 'resolved_at', 'label' => 'Resolved'],
            ['key' => 'ticket_ref', 'label' => 'Ticket ref'],
            ['key' => 'notes', 'label' => 'Notes'],
        ]));
    }

    /* POST /claims — manual claim */
    public function store(StoreClaimRequest $request)
    {
        $b = $request->all();
        $amount = (float) $b['amount'];

        $subOrderId = isset($b['sub_order_id']) ? trim((string) $b['sub_order_id']) : '';

        $orderId = null;
        if ($subOrderId !== '') {
            $order = DB::selectOne(
                'SELECT * FROM orders WHERE workspace_id = ? AND sub_order_id = ?',
                [$this->wsId($request), $subOrderId]
            );
            $orderId = $order->id ?? null;
        }

        $trimOrNull = static fn ($v) => (is_string($v) && trim($v) !== '') ? trim($v) : null;
        $id = Helpers::uid('clm');

        DB::insert(
            "INSERT INTO claims (id, workspace_id, order_id, sub_order_id, type, amount, status, deadline, ticket_ref, notes, created_by)
             VALUES (?, ?, ?, ?, ?, ?, 'draft', ?, ?, ?, ?)",
            [
                $id, $this->wsId($request), $orderId, $subOrderId !== '' ? $subOrderId : null,
                $b['type'], Helpers::round2($amount),
                $b['deadline'] ?? null ?: null,
                $trimOrNull($b['ticket_ref'] ?? null),
                $trimOrNull($b['notes'] ?? null),
                $this->user($request)->id,
            ]
        );

        return response()->json([
            'item' => Num::row(DB::selectOne('SELECT * FROM claims WHERE id = ?', [$id]), 'claims'),
        ], 201);
    }

    /* PATCH /claims/:id — edit fields + move through the pipeline */
    public function update(Request $request, string $id)
    {
        $c = DB::selectOne('SELECT * FROM claims WHERE id = ? AND workspace_id = ?', [$id, $this->wsId($request)]);
        if (!$c) {
            throw new ApiError(404, 'Claim not found');
        }

        $b = $request->all();
        $newStatus = $b['status'] ?? null;

        if ($newStatus && $newStatus !== $c->status) {
            $allowed = self::FLOW[$c->status] ?? [];
            if (!in_array($newStatus, $allowed, true)) {
                $to = $allowed ? implode(', ', $allowed) : 'nowhere';
                throw new ApiError(409, "A {$c->status} claim can only move to: {$to}");
            }

            $stamps = ['filed' => 'filed_at', 'approved' => null, 'rejected' => 'resolved_at', 'paid' => 'resolved_at'];
            $stamp = $stamps[$newStatus] ?? null;

            if ($stamp) {
                DB::update(
                    "UPDATE claims SET status = ?, {$stamp} = ?, updated_at = ? WHERE id = ?",
                    [$newStatus, Helpers::now(), Helpers::now(), $c->id]
                );
            } else {
                DB::update(
                    'UPDATE claims SET status = ?, updated_at = ? WHERE id = ?',
                    [$newStatus, Helpers::now(), $c->id]
                );
            }

            if ($newStatus === 'paid') {
                DB::update(
                    'UPDATE claims SET recovered = COALESCE(?, recovered, amount) WHERE id = ?',
                    [array_key_exists('recovered', $b) ? Helpers::round2((float) $b['recovered']) : null, $c->id]
                );

                if ($c->return_id) {
                    DB::update(
                        "UPDATE returns SET status = 'resolved', updated_at = ? WHERE id = ?",
                        [Helpers::now(), $c->return_id]
                    );
                }
            }
        }

        $trimOrNull = static fn ($v) => (is_string($v) && trim($v) !== '') ? trim($v) : null;

        DB::update(
            'UPDATE claims SET amount = COALESCE(?, amount), recovered = COALESCE(?, recovered),
               deadline = COALESCE(?, deadline), ticket_ref = COALESCE(?, ticket_ref), notes = COALESCE(?, notes),
               updated_at = ? WHERE id = ?',
            [
                array_key_exists('amount', $b) ? Helpers::round2((float) $b['amount']) : null,
                array_key_exists('recovered', $b) ? Helpers::round2((float) $b['recovered']) : null,
                ($b['deadline'] ?? null) ?: null,
                $trimOrNull($b['ticket_ref'] ?? null),
                $trimOrNull($b['notes'] ?? null),
                Helpers::now(),
                $c->id,
            ]
        );

        return response()->json([
            'item' => Num::row(DB::selectOne('SELECT * FROM claims WHERE id = ?', [$c->id]), 'claims'),
        ]);
    }

    /* DELETE /claims/:id — drafts only */
    public function destroy(Request $request, string $id)
    {
        $c = DB::selectOne('SELECT * FROM claims WHERE id = ? AND workspace_id = ?', [$id, $this->wsId($request)]);
        if (!$c) {
            throw new ApiError(404, 'Claim not found');
        }
        if ($c->status !== 'draft') {
            throw new ApiError(409, 'Only draft claims can be deleted');
        }

        if ($c->return_id) {
            DB::update('UPDATE returns SET claim_id = NULL WHERE id = ?', [$c->return_id]);
        }
        DB::delete('DELETE FROM claims WHERE id = ?', [$c->id]);

        return response()->json(['ok' => true]);
    }
}

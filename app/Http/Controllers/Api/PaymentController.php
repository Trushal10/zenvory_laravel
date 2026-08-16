<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiError;
use App\Http\Requests\StorePayoutRequest;
use App\Http\Resources\PayoutResource;
use App\Http\Resources\SettlementResource;
use App\Services\PayoutReconcileService;
use App\Support\Helpers;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The money-in module: what the marketplace says it settled, and what the bank
 * actually credited.
 *
 * Two lists that only make sense side by side — an order's settlement is a
 * promise, a payout is the money — so both live on one controller, and both
 * carry payout_mismatched: the workspace-wide count of bank credits that
 * disagree with the settlements dated around them. That is the number behind the
 * warning banner, so it rides on either list's response and is scoped by neither
 * one's filters — the seller sees it whichever tab is open and whatever the list
 * has been narrowed to.
 */
class PaymentController extends ApiController
{
    private const SETTLEMENT_SORTS = ['settlement_date', 'order_date', 'settlement_amount', 'sub_order_id'];

    private const PAYOUT_SORTS = ['credited_on', 'amount', 'matched_amount', 'variance', 'status', 'created_at'];

    private const PAYOUT_STATUSES = ['unreconciled', 'matched', 'short', 'over'];

    /**
     * How many bank credits in this workspace disagree with their settlements.
     *
     * Workspace-wide on purpose, and read by both tabs: it is the number behind
     * the warning banner, so no filter on either list may take it off the screen.
     * Deriving it from the payouts tab's own statusCounts would do exactly that —
     * narrowing that list to "Matched" would leave short-paid credits on the
     * books with nothing on the page saying so.
     */
    private function mismatchedCount(Request $request): int
    {
        return (int) DB::selectOne(
            "SELECT COUNT(*) AS n FROM bank_payouts WHERE workspace_id = ? AND status IN ('short','over')",
            [$this->wsId($request)]
        )->n;
    }

    /* ---------------- order settlements ---------------- */

    private function settlementFilter(Request $request): array
    {
        $q = Helpers::listParams($request)['q'];

        /* Cancelled lines never settle — nothing shipped, so nothing is owed.
           Leaving them in would inflate "awaiting settlement" with money that is
           never coming. PnlService takes the same view (a cancelled order's
           economics are all zero). */
        $where = "WHERE o.workspace_id = ? AND o.status <> 'cancelled'";
        $args = [$this->wsId($request)];

        $payment = $request->query('payment_status');
        if ($payment && in_array($payment, ['pending', 'settled'], true)) {
            $where .= ' AND o.payment_status = ?';
            $args[] = $payment;
        }

        /* The range reads whichever date the row actually has: a settled line is
           filed under the day the money landed, an unsettled one under the day it
           was ordered. Filtering on settlement_date alone would hide every
           pending line — exactly the rows a seller opens this page to find. */
        if ($request->query('date_from')) {
            $where .= ' AND COALESCE(o.settlement_date, o.order_date) >= ?';
            $args[] = $request->query('date_from');
        }
        if ($request->query('date_to')) {
            $where .= ' AND COALESCE(o.settlement_date, o.order_date) <= ?';
            $args[] = $request->query('date_to');
        }

        /* sub_order_id / sku are utf8mb4_bin, so the free-text search asks for
           _unicode_ci back explicitly — the same as OrderController does. */
        if ($q !== '') {
            $where .= ' AND (o.sub_order_id COLLATE utf8mb4_unicode_ci LIKE ?
                          OR o.sku COLLATE utf8mb4_unicode_ci LIKE ?
                          OR o.product_name LIKE ?)';
            array_push($args, "%{$q}%", "%{$q}%", "%{$q}%");
        }

        return [$where, $args];
    }

    /* GET /payments/settlements */
    public function settlements(Request $request)
    {
        ['page' => $page, 'limit' => $limit, 'offset' => $offset, 'sort' => $sort, 'dir' => $dir] =
            Helpers::listParams($request, 'settlement_date');

        [$where, $args] = $this->settlementFilter($request);
        $sortCol = in_array($sort, self::SETTLEMENT_SORTS, true) ? $sort : 'settlement_date';

        $total = (int) DB::selectOne("SELECT COUNT(*) AS n FROM orders o {$where}", $args)->n;

        /* Fees follow PnlService's rule: the payment report's own breakdown when
           it shipped one, otherwise what the credit implies. */
        $sum = DB::selectOne(
            "SELECT
               COALESCE(SUM(CASE WHEN o.payment_status = 'settled' THEN o.settlement_amount ELSE 0 END), 0) AS settled_amount,
               SUM(CASE WHEN o.payment_status <> 'settled' THEN 1 ELSE 0 END) AS pending_count,
               COALESCE(SUM(CASE WHEN o.payment_status <> 'settled' THEN o.selling_price ELSE 0 END), 0) AS pending_value,
               COALESCE(SUM(CASE WHEN o.payment_status = 'settled'
                    THEN COALESCE(o.fees_total, GREATEST(o.selling_price - o.settlement_amount, 0))
                    ELSE 0 END), 0) AS fees_total
             FROM orders o {$where}",
            $args
        );

        /* created_at as the tie-break: settlement_date is NULL on every pending
           line, so without it their order would wobble between requests. */
        $rows = Num::rows(DB::select(
            "SELECT o.* FROM orders o {$where} ORDER BY o.{$sortCol} {$dir}, o.created_at DESC LIMIT ? OFFSET ?",
            [...$args, $limit, $offset]
        ), 'orders');

        return response()->json([
            'items' => SettlementResource::collection($rows)->resolve(),
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'summary' => [
                'settled_amount' => Helpers::round2($sum->settled_amount),
                'pending_count' => (int) $sum->pending_count,
                'pending_value' => Helpers::round2($sum->pending_value),
                'fees_total' => Helpers::round2($sum->fees_total),
                'payout_mismatched' => $this->mismatchedCount($request),
            ],
        ]);
    }

    /* GET /payments/settlements/export */
    public function exportSettlements(Request $request)
    {
        [$where, $args] = $this->settlementFilter($request);

        $rows = Num::rows(DB::select(
            "SELECT o.* FROM orders o {$where}
             ORDER BY COALESCE(o.settlement_date, o.order_date) DESC LIMIT 20000",
            $args
        ), 'orders');

        $items = SettlementResource::collection($rows)->resolve();

        return Helpers::sendCSV('settlements.csv', Helpers::toCSV($items, [
            ['key' => 'sub_order_id', 'label' => 'Sub-order ID'],
            ['key' => 'order_date', 'label' => 'Order date'],
            ['key' => 'sku', 'label' => 'SKU'],
            ['key' => 'product_name', 'label' => 'Product'],
            ['key' => 'qty', 'label' => 'Qty'],
            ['key' => 'status', 'label' => 'Order status'],
            ['key' => 'payment_status', 'label' => 'Payment'],
            ['key' => 'gross', 'label' => 'Gross'],
            ['key' => 'settlement_amount', 'label' => 'Settlement'],
            ['key' => 'settlement_date', 'label' => 'Settled on'],
            ['key' => 'fees', 'label' => 'Fees'],
        ]));
    }

    /* ---------------- bank payouts ---------------- */

    /* GET /payments/payouts */
    public function payouts(Request $request)
    {
        ['page' => $page, 'limit' => $limit, 'offset' => $offset, 'sort' => $sort, 'dir' => $dir, 'q' => $q] =
            Helpers::listParams($request, 'credited_on');

        $where = 'WHERE b.workspace_id = ?';
        $args = [$this->wsId($request)];

        $status = $request->query('status');
        if ($status && in_array($status, self::PAYOUT_STATUSES, true)) {
            $where .= ' AND b.status = ?';
            $args[] = $status;
        }

        // reference is utf8mb4_bin (a UTR is an identity), so searching it needs
        // _unicode_ci back or "abc123" would miss "ABC123".
        if ($q !== '') {
            $where .= ' AND (b.reference COLLATE utf8mb4_unicode_ci LIKE ? OR b.marketplace LIKE ? OR b.notes LIKE ?)';
            array_push($args, "%{$q}%", "%{$q}%", "%{$q}%");
        }

        $sortCol = in_array($sort, self::PAYOUT_SORTS, true) ? $sort : 'credited_on';

        $total = (int) DB::selectOne("SELECT COUNT(*) AS n FROM bank_payouts b {$where}", $args)->n;

        $statusCounts = [];
        foreach (DB::select("SELECT b.status, COUNT(*) AS n FROM bank_payouts b {$where} GROUP BY b.status", $args) as $s) {
            $statusCounts[$s->status] = (int) $s->n;
        }

        $totals = DB::selectOne(
            "SELECT COALESCE(SUM(b.amount), 0) AS credited,
                    COALESCE(SUM(b.matched_amount), 0) AS matched,
                    COALESCE(SUM(b.variance), 0) AS variance
             FROM bank_payouts b {$where}",
            $args
        );

        $rows = Num::rows(DB::select(
            "SELECT b.*, u.name AS created_by_name
             FROM bank_payouts b LEFT JOIN users u ON u.id = b.created_by
             {$where} ORDER BY b.{$sortCol} {$dir}, b.created_at DESC LIMIT ? OFFSET ?",
            [...$args, $limit, $offset]
        ), 'bank_payouts');

        return response()->json([
            'items' => PayoutResource::collection($rows)->resolve(),
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            // an empty PHP array encodes as [] — the client expects an object here
            'statusCounts' => (object) $statusCounts,
            // the banner's number, workspace-wide — statusCounts moves with the
            // status filter, so it cannot be the thing a warning depends on
            'payout_mismatched' => $this->mismatchedCount($request),
            'totals' => [
                'credited' => Helpers::round2($totals->credited),
                'matched' => Helpers::round2($totals->matched),
                'variance' => Helpers::round2($totals->variance),
            ],
        ]);
    }

    /* POST /payments/payouts — log a bank credit */
    public function storePayout(StorePayoutRequest $request)
    {
        $b = $request->all();
        $trimOrNull = static fn ($v) => (is_string($v) && trim($v) !== '') ? trim($v) : null;
        $id = Helpers::uid('pyt'); // the prefix the seeded payouts already carry

        /* status ('unreconciled'), matched_count (0) and the timestamps are left
           to the schema's defaults — a freshly logged credit has been matched
           against nothing, and the NULL matched_amount says exactly that. */
        DB::insert(
            'INSERT INTO bank_payouts (id, workspace_id, marketplace, amount, credited_on, reference, notes, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $id,
                $this->wsId($request),
                $trimOrNull($b['marketplace'] ?? null) ?? 'meesho',
                Helpers::round2((float) $b['amount']),
                $b['credited_on'],
                $trimOrNull($b['reference'] ?? null),
                $trimOrNull($b['notes'] ?? null),
                $this->user($request)->id,
            ]
        );

        $row = Num::row(DB::selectOne('SELECT * FROM bank_payouts WHERE id = ?', [$id]), 'bank_payouts');

        return response()->json(['item' => (new PayoutResource($row))->resolve()], 201);
    }

    /* POST /payments/payouts/:id/reconcile — run the match */
    public function reconcile(Request $request, string $id)
    {
        $p = DB::selectOne(
            'SELECT * FROM bank_payouts WHERE id = ? AND workspace_id = ?',
            [$id, $this->wsId($request)]
        );
        if (!$p) {
            throw new ApiError(404, 'Payout not found');
        }

        // Deliberately re-runnable: settlements for a cycle keep arriving after
        // the credit does, so a payout matched today can be worth matching again
        // next week. The service overwrites the verdict rather than appending.
        $item = PayoutReconcileService::run($p);

        return response()->json(['item' => (new PayoutResource($item))->resolve()]);
    }

    /* DELETE /payments/payouts/:id — unreconciled rows only */
    public function destroyPayout(Request $request, string $id)
    {
        $p = DB::selectOne(
            'SELECT * FROM bank_payouts WHERE id = ? AND workspace_id = ?',
            [$id, $this->wsId($request)]
        );
        if (!$p) {
            throw new ApiError(404, 'Payout not found');
        }

        /* A reconciled payout is part of the money trail — it is the record that
           a shortfall was found. Correcting one is a re-reconcile, not a delete. */
        if ($p->status !== 'unreconciled') {
            throw new ApiError(409, 'Only unreconciled payouts can be deleted');
        }

        DB::delete('DELETE FROM bank_payouts WHERE id = ?', [$p->id]);

        return response()->json(['ok' => true]);
    }
}

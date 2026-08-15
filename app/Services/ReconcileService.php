<?php

namespace App\Services;

use App\Support\Helpers;
use Illuminate\Support\Facades\DB;

/**
 * Reconciliation pass. Port of services/reconcile.js.
 *
 * Runs after every import commit and on demand (POST /alerts/scan).
 * Cross-checks orders <-> payments <-> returns and raises deduped alerts:
 *   1. missing_return      — return in transit past its expected date
 *   2. settlement_pending  — delivered N+ days ago, no settlement yet
 *   3. loss_sku            — SKU losing money over the last 30 days
 *   4. low_stock           — at/below reorder point
 *   5. claim_window        — actionable issue nearing the claim deadline
 */
class ReconcileService
{
    public static function run($ws): array
    {
        $results = ['missingReturns' => 0, 'settlementPending' => 0, 'lossSkus' => 0, 'lowStock' => 0];
        $today = gmdate('Y-m-d');

        /* 1. Overdue returns -> flag missing + suggest a claim */
        $overdue = DB::select(
            "SELECT * FROM returns WHERE workspace_id = ? AND status = 'in_transit' AND expected_date < ?",
            [$ws->id, $today]
        );

        foreach ($overdue as $r) {
            DB::update("UPDATE returns SET status = 'missing' WHERE id = ?", [$r->id]);
            $results['missingReturns']++;

            $kind = $r->return_type === 'rto' ? 'courier' : 'missing-return';
            $deadline = Helpers::addDays($r->expected_date, (int) $ws->claim_window_days);

            AlertService::raise($ws->id, [
                'type' => 'missing_return',
                'severity' => 'critical',
                'title' => "Return not received — {$r->sub_order_id}",
                'body' => "Expected by {$r->expected_date}, still not delivered back. File a {$kind} claim before the window closes ({$deadline}).",
                'entityKind' => 'return',
                'entityId' => $r->id,
                'dedupeKey' => "missret:{$r->id}",
            ]);
        }

        /* 2. Delivered but unsettled beyond the wait window */
        $cutoff = Helpers::daysAgo((int) $ws->settle_wait_days);
        $unsettled = DB::select(
            "SELECT * FROM orders WHERE workspace_id = ? AND status = 'delivered'
               AND payment_status = 'pending' AND order_date < ?",
            [$ws->id, $cutoff]
        );

        foreach ($unsettled as $o) {
            $results['settlementPending']++;
            AlertService::raise($ws->id, [
                'type' => 'settlement_pending',
                'severity' => 'warn',
                'title' => "Payment overdue — {$o->sub_order_id}",
                'body' => "Delivered on {$o->order_date} but no settlement after {$ws->settle_wait_days} days. Check the next payment report or raise a ticket.",
                'entityKind' => 'order',
                'entityId' => $o->id,
                'dedupeKey' => "unsettled:{$o->id}",
            ]);
        }

        /* 3. Loss-making SKUs (last 30 days, min 3 orders) */
        $skuRows = DB::select(
            "SELECT o.sku, COUNT(*) AS n,
                SUM(CASE WHEN o.payment_status='settled' THEN o.settlement_amount ELSE o.selling_price * 0.78 END) AS revenue,
                SUM((p.cost_price + p.packaging_cost) * o.qty) AS cost
             FROM orders o JOIN products p ON p.id = o.product_id
             WHERE o.workspace_id = ? AND o.order_date >= ? AND o.status != 'cancelled'
             GROUP BY o.sku HAVING n >= 3",
            [$ws->id, Helpers::daysAgo(30)]
        );

        foreach ($skuRows as $s) {
            $margin = Helpers::round2(((float) ($s->revenue ?? 0)) - ((float) ($s->cost ?? 0)));
            if ($margin < 0) {
                $results['lossSkus']++;
                $lost = abs($margin);
                AlertService::raise($ws->id, [
                    'type' => 'loss_sku',
                    'severity' => 'critical',
                    'title' => "{$s->sku} is losing money",
                    'body' => "Roughly ₹{$lost} lost across {$s->n} orders in the last 30 days. Review pricing, cost, or pause the listing.",
                    'entityKind' => 'product',
                    'entityId' => $s->sku,
                    'dedupeKey' => 'loss:' . $s->sku . ':' . substr($today, 0, 7),
                ]);
            }
        }

        /* 4. Low stock */
        foreach (StockService::lowStockProducts($ws) as $p) {
            $results['lowStock']++;
            $out = $p->stock_qty <= 0;
            $reorder = $p->reorder_point ?? $ws->low_stock_default;

            AlertService::raise($ws->id, [
                'type' => 'low_stock',
                'severity' => $out ? 'critical' : 'warn',
                'title' => $out ? "{$p->sku} is out of stock" : "{$p->sku} is running low",
                'body' => "{$p->name}: {$p->stock_qty} left (reorder point {$reorder}).",
                'entityKind' => 'product',
                'entityId' => $p->id,
                'dedupeKey' => "lowstock:{$p->id}:{$p->stock_qty}",
            ]);
        }

        /* 5. Claim windows closing (missing returns without a claim) */
        $claimable = DB::select(
            "SELECT * FROM returns WHERE workspace_id = ? AND status = 'missing' AND claim_id IS NULL",
            [$ws->id]
        );

        foreach ($claimable as $r) {
            $deadline = Helpers::addDays($r->expected_date ?: $today, (int) $ws->claim_window_days);
            if ($deadline >= $today) {
                $what = $r->return_type === 'rto' ? 'RTO' : 'return';
                AlertService::raise($ws->id, [
                    'type' => 'claim_window',
                    'severity' => 'warn',
                    'title' => "Claim window closing — {$r->sub_order_id}",
                    'body' => "File before {$deadline} to recover this {$what}.",
                    'entityKind' => 'return',
                    'entityId' => $r->id,
                    'dedupeKey' => "claimwin:{$r->id}",
                ]);
            }
        }

        return $results;
    }
}

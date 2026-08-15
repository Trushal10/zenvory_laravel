<?php

namespace App\Services;

use App\Support\Helpers;
use App\Support\Num;
use Illuminate\Support\Facades\DB;

/**
 * Per-order economics. Port of services/pnl.js.
 *
 * Model (documented in FUNCTIONAL_SPEC.md §7):
 *   gross      = selling_price (per line, listed value)
 *   settlement = net amount credited by the marketplace (may be negative on returns)
 *   fees       = gross − settlement (when settled), or fees_total when the payment
 *                report supplies a fee breakdown
 *   cogs       = cost_price × qty   (lost only when goods don't come back)
 *   packaging  = packaging_cost × qty (always consumed once shipped)
 *   recovered  = paid claim amount tied to this order
 *
 * Profit:
 *   delivered / exchange   : settlement − cogs − packaging
 *   return / rto, restocked: settlement − packaging            (goods recovered)
 *   return / rto, missing  : settlement − cogs − packaging + recovered
 *   cancelled              : 0 (never shipped → nothing consumed)
 *   not yet settled        : estimated = gross×(1−est_fee) − cogs − packaging  [flagged]
 *
 * The fee estimate is per workspace (workspaces.est_fee_rate, collected in the
 * setup wizard). The default stays at exactly 0.22 in every signature and
 * fallback below, so a workspace that never changed it produces the same
 * numbers, to the rupee, as before the column existed.
 */
class PnlService
{
    /** Read the workspace's fee estimate off a workspace row, falling back to 0.22. */
    public static function feeRateOf($ws): float
    {
        $rate = $ws->est_fee_rate ?? null;

        return is_numeric($rate) ? (float) $rate : SetupValidator::DEFAULT_EST_FEE_RATE;
    }

    /** Same, for callers that hold only a workspace id. */
    public static function workspaceFeeRate(string $wsId): float
    {
        $ws = DB::selectOne('SELECT est_fee_rate FROM workspaces WHERE id = ?', [$wsId]);

        return self::feeRateOf($ws);
    }

    /**
     * The economics block for one order row.
     *
     * $o is a row carrying at least qty, selling_price, status, payment_status,
     * settlement_amount, fees_total and the derived _restocked flag.
     * $product supplies cost_price / packaging_cost (may be null on an unlinked SKU).
     */
    public static function orderEconomics($o, ?array $product = null, $claimPaid = 0, ?float $estFeeRate = null): array
    {
        $estFeeRate ??= SetupValidator::DEFAULT_EST_FEE_RATE;

        $qty = (int) ($o->qty ?? 0) ?: 1;
        $cogs = Helpers::round2(((float) ($product['cost_price'] ?? 0)) * $qty);
        $packaging = Helpers::round2(((float) ($product['packaging_cost'] ?? 0)) * $qty);
        $gross = Helpers::round2((float) ($o->selling_price ?? 0));

        if (($o->status ?? null) === 'cancelled') {
            return [
                'gross' => $gross, 'settlement' => 0, 'fees' => 0, 'cogs' => 0,
                'packaging' => 0, 'recovered' => 0, 'profit' => 0, 'estimated' => false,
            ];
        }

        $settled = ($o->payment_status ?? null) === 'settled' && ($o->settlement_amount ?? null) !== null;
        $settlement = $settled ? Helpers::round2((float) $o->settlement_amount) : null;

        $rate = is_numeric($estFeeRate) ? (float) $estFeeRate : SetupValidator::DEFAULT_EST_FEE_RATE;

        if ($settled) {
            // fees_total when the payment report shipped a breakdown, else what
            // the payout implies. `?? ` not `?:` — a genuine 0 fee stands.
            $fees = Helpers::round2($o->fees_total ?? max(0, $gross - $settlement));
        } else {
            $fees = Helpers::round2($gross * $rate);
        }

        $isReturn = ($o->status ?? null) === 'return' || ($o->status ?? null) === 'rto';
        $goodsRecovered = $isReturn && !empty($o->_restocked);

        $revenue = $settled ? $settlement : Helpers::round2($gross - $fees);
        $claimPaid = (float) ($claimPaid ?: 0);

        if ($isReturn && $goodsRecovered) {
            $profit = Helpers::round2($revenue - $packaging);
        } else {
            $profit = Helpers::round2($revenue - $cogs - $packaging + $claimPaid);
        }

        return [
            'gross' => $gross,
            'settlement' => $settlement,
            'fees' => $fees,
            'cogs' => ($isReturn && $goodsRecovered) ? 0 : $cogs,
            'packaging' => $packaging,
            'recovered' => Helpers::round2($claimPaid),
            'profit' => $profit,
            'estimated' => !$settled,
        ];
    }

    /**
     * Orders joined with product costs, the return restock flag and paid claims,
     * within a range. Returns rows with an `eco` block attached.
     */
    public static function loadOrderEconomics(string $wsId, array $range = [], ?float $estFeeRate = null): array
    {
        $rate = $estFeeRate ?? self::workspaceFeeRate($wsId);

        $sql = "
            SELECT o.*, p.cost_price, p.packaging_cost, p.name AS pname,
              (SELECT MAX(r.restocked) FROM returns r WHERE r.order_id = o.id) AS _restocked,
              (SELECT COALESCE(SUM(c.recovered), 0) FROM claims c WHERE c.order_id = o.id AND c.status = 'paid') AS _claim_paid
            FROM orders o LEFT JOIN products p ON p.id = o.product_id
            WHERE o.workspace_id = ?";
        $args = [$wsId];

        if (!empty($range['from'])) {
            $sql .= ' AND o.order_date >= ?';
            $args[] = $range['from'];
        }
        if (!empty($range['to'])) {
            $sql .= ' AND o.order_date <= ?';
            $args[] = $range['to'];
        }
        if (!empty($range['sku'])) {
            $sql .= ' AND o.sku = ?';
            $args[] = $range['sku'];
        }

        $rows = Num::rows(DB::select($sql, $args), 'orders');

        return array_map(static function ($o) use ($rate) {
            $o->eco = self::orderEconomics(
                $o,
                ['cost_price' => $o->cost_price, 'packaging_cost' => $o->packaging_cost],
                $o->_claim_paid,
                $rate
            );

            return $o;
        }, $rows);
    }

    private static function zeroAgg(): array
    {
        return [
            'orders' => 0, 'units' => 0, 'delivered' => 0, 'returns' => 0, 'rto' => 0, 'cancelled' => 0,
            'gross' => 0, 'settlement' => 0, 'fees' => 0, 'cogs' => 0, 'packaging' => 0,
            'recovered' => 0, 'profit' => 0, 'estimatedCount' => 0,
        ];
    }

    /** Fold one order row into a running aggregate (mutates and returns $agg). */
    private static function fold(array $agg, $row): array
    {
        $eco = $row->eco;

        $agg['orders'] += 1;
        $agg['units'] += ((int) ($row->qty ?? 0)) ?: 1;

        if (in_array($row->status, ['delivered', 'exchange', 'shipped'], true)) {
            $agg['delivered'] += 1;
        }
        if ($row->status === 'return') {
            $agg['returns'] += 1;
        }
        if ($row->status === 'rto') {
            $agg['rto'] += 1;
        }
        if ($row->status === 'cancelled') {
            $agg['cancelled'] += 1;
        }

        $agg['gross'] += $eco['gross'];
        $agg['settlement'] += $eco['settlement'] ?? 0;
        $agg['fees'] += $eco['fees'];
        $agg['cogs'] += $eco['cogs'];
        $agg['packaging'] += $eco['packaging'];
        $agg['recovered'] += $eco['recovered'];
        $agg['profit'] += $eco['profit'];

        if ($eco['estimated'] && $row->status !== 'cancelled') {
            $agg['estimatedCount'] += 1;
        }

        return $agg;
    }

    private static function roundAgg(array $a): array
    {
        return array_map(static fn ($v) => Helpers::round2($v), $a);
    }

    /** Period totals + return rate + estimated-order count. */
    public static function summary(string $wsId, array $range = [], ?float $estFeeRate = null): array
    {
        $rows = self::loadOrderEconomics($wsId, $range, $estFeeRate);

        $agg = self::zeroAgg();
        foreach ($rows as $r) {
            $agg = self::fold($agg, $r);
        }

        $total = self::roundAgg($agg);
        $total['returnRate'] = $total['orders']
            ? Helpers::round2((($total['returns'] + $total['rto']) / $total['orders']) * 100)
            : 0;

        return $total;
    }

    /** Per-SKU totals with return rate and margin %, sorted by profit desc. */
    public static function bySku(string $wsId, array $range = [], ?float $estFeeRate = null): array
    {
        $rows = self::loadOrderEconomics($wsId, $range, $estFeeRate);

        $map = [];
        foreach ($rows as $r) {
            if (!isset($map[$r->sku])) {
                $map[$r->sku] = array_merge(
                    ['sku' => $r->sku, 'name' => $r->pname ?: $r->product_name],
                    self::zeroAgg()
                );
            }
            $sku = $map[$r->sku]['sku'];
            $name = $map[$r->sku]['name'];
            $map[$r->sku] = self::fold($map[$r->sku], $r);
            $map[$r->sku]['sku'] = $sku;
            $map[$r->sku]['name'] = $name;
        }

        $out = [];
        foreach ($map as $a) {
            $sku = $a['sku'];
            $name = $a['name'];
            unset($a['sku'], $a['name']);

            $row = self::roundAgg($a);
            $row['sku'] = $sku;
            $row['name'] = $name;
            $row['returnRate'] = $row['orders']
                ? Helpers::round2((($row['returns'] + $row['rto']) / $row['orders']) * 100)
                : 0;
            $row['marginPct'] = $row['settlement']
                ? Helpers::round2(($row['profit'] / $row['settlement']) * 100)
                : null;

            $out[] = $row;
        }

        usort($out, static fn ($x, $y) => $y['profit'] <=> $x['profit']);

        return $out;
    }

    /** Per-day totals, sorted by date ascending — the chart series. */
    public static function byDay(string $wsId, array $range = [], ?float $estFeeRate = null): array
    {
        $rows = self::loadOrderEconomics($wsId, $range, $estFeeRate);

        $map = [];
        foreach ($rows as $r) {
            $d = substr((string) ($r->order_date ?? ''), 0, 10) ?: 'unknown';
            if (!isset($map[$d])) {
                $map[$d] = array_merge(['date' => $d], self::zeroAgg());
            }
            $date = $map[$d]['date'];
            $map[$d] = self::fold($map[$d], $r);
            $map[$d]['date'] = $date;
        }

        $out = [];
        foreach ($map as $a) {
            $date = $a['date'];
            unset($a['date']);
            $row = self::roundAgg($a);
            $row['date'] = $date;
            $out[] = $row;
        }

        usort($out, static fn ($x, $y) => strcmp($x['date'], $y['date']));

        return $out;
    }
}

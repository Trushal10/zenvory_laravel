<?php

namespace App\Services;

use App\Support\Helpers;

/**
 * Seller insights — the same questions asked of two windows.
 *
 * Everything on this page is period-over-period: a figure on its own tells a
 * seller nothing they don't already feel, but "profit is down 18% on the month
 * before" is a decision. So every pass below runs twice, over the current
 * window and over the one immediately before it, and the page reports the pair.
 *
 * The economics are NOT recomputed here. PnlService::loadOrderEconomics() is the
 * one place that knows how a rupee becomes profit — settlement when the payment
 * report has landed, the workspace's fee estimate until it does, minus COGS and
 * packaging, plus whatever a paid claim clawed back. This service loads those
 * rows and folds them; a second profit formula living here would drift from the
 * P&L page within a release and the seller would be told two different numbers.
 *
 * Cancelled lines are folded out of every money figure: nothing shipped, so no
 * gross was earned and no cost was consumed. They still count as orders, which
 * is what makes the return rate here identical to the P&L page's.
 */
class InsightService
{
    /** The windows the API accepts. Anything else is read as 30. */
    public const RANGES = [7, 30, 90];

    /** Clamp a ?days= value onto one of the three offered windows. */
    public static function days($value): int
    {
        $n = (int) $value;

        return in_array($n, self::RANGES, true) ? $n : 30;
    }

    /**
     * The two windows this module compares, both ends inclusive.
     *
     * A 30-day window is 30 dates, and the previous window is the 30 dates
     * immediately before it — they share no day. The dashboard's cruder
     * daysAgo($d) / daysAgo($d * 2) split lets the boundary date fall inside
     * both windows; harmless for one headline delta, but here it would
     * double-count that day in seven KPIs, the trend and the SKU ranking.
     */
    public static function windows(int $days): array
    {
        return [
            'range' => [
                'from' => Helpers::daysAgo($days - 1),
                'to' => Helpers::daysAgo(0),
            ],
            'prev_range' => [
                'from' => Helpers::daysAgo($days * 2 - 1),
                'to' => Helpers::daysAgo($days),
            ],
        ];
    }

    /**
     * Percentage change against the prior window, 2dp.
     *
     * abs() on the divisor so a move away from a loss reads positive: −500 to
     * −200 is +60%, not −60%. A zero baseline has no percentage at all, so it
     * reports 0 rather than an infinity the client would have to special-case.
     */
    private static function delta(float $value, float $prev): float
    {
        return $prev == 0.0 ? 0.0 : Helpers::round2((($value - $prev) / abs($prev)) * 100);
    }

    /** Profit ÷ gross, as a percentage. Gross is the figure shown beside it. */
    private static function margin(float $profit, float $gross): float
    {
        return $gross == 0.0 ? 0.0 : Helpers::round2(($profit / $gross) * 100);
    }

    /** The headline figures for one window's order rows. */
    private static function totals(array $rows): array
    {
        $orders = 0;
        $shipped = 0;   // everything that actually moved — the money denominator
        $returned = 0;
        $gross = 0.0;
        $settlement = 0.0;
        $profit = 0.0;
        $skus = [];

        foreach ($rows as $o) {
            $orders++;

            if ($o->status === 'return' || $o->status === 'rto') {
                $returned++;
            }
            if ($o->status === 'cancelled') {
                continue; // never shipped: no gross earned, no cost consumed
            }

            $shipped++;
            $gross += $o->eco['gross'];
            $settlement += $o->eco['settlement'] ?? 0;
            $profit += $o->eco['profit'];

            if ($o->sku !== null && $o->sku !== '') {
                $skus[$o->sku] = true;
            }
        }

        return [
            'orders' => $orders,
            'gross' => Helpers::round2($gross),
            'settlement' => Helpers::round2($settlement),
            'profit' => Helpers::round2($profit),
            // Same definition as PnlService::summary()'s returnRate, so the two
            // pages never disagree about how leaky the month was.
            'return_rate' => $orders ? Helpers::round2(($returned / $orders) * 100) : 0.0,
            // Divided by shipped lines, not all of them: a cancelled order
            // contributed no gross and would drag the average down as a phantom.
            'avg_order_value' => $shipped ? Helpers::round2($gross / $shipped) : 0.0,
            'active_skus' => count($skus),
        ];
    }

    /**
     * Daily buckets across the window, zero-filled.
     *
     * A quiet Sunday is a real zero and the trend line should show it dip; if
     * only the days that had orders were emitted, the chart would space them
     * evenly and quietly hide the gap.
     */
    private static function trend(array $rows, string $from, string $to): array
    {
        $buckets = [];
        for ($d = $from; $d <= $to; $d = Helpers::addDays($d, 1)) {
            $buckets[$d] = ['date' => $d, 'orders' => 0, 'gross' => 0.0, 'profit' => 0.0];
        }

        foreach ($rows as $o) {
            $d = substr((string) ($o->order_date ?? ''), 0, 10);
            if (!isset($buckets[$d])) {
                continue;
            }

            $buckets[$d]['orders']++;
            if ($o->status === 'cancelled') {
                continue;
            }

            $buckets[$d]['gross'] += $o->eco['gross'];
            $buckets[$d]['profit'] += $o->eco['profit'];
        }

        return array_values(array_map(static fn ($b) => [
            'date' => $b['date'],
            'orders' => $b['orders'],
            'gross' => Helpers::round2($b['gross']),
            'profit' => Helpers::round2($b['profit']),
        ], $buckets));
    }

    /**
     * Per-SKU totals for the window, most profitable first.
     *
     * `share` is the SKU's cut of gross — carried here rather than recomputed by
     * every caller, because the concentration panel and the CSV both want it.
     */
    private static function perSku(array $rows, float $totalGross): array
    {
        $map = [];

        foreach ($rows as $o) {
            if ($o->status === 'cancelled' || $o->sku === null || $o->sku === '') {
                continue;
            }

            if (!isset($map[$o->sku])) {
                $map[$o->sku] = [
                    'sku' => $o->sku,
                    // products.name where the line is linked, the marketplace's
                    // own title where it is not.
                    'product_name' => $o->pname ?: $o->product_name,
                    'orders' => 0, 'units' => 0, 'gross' => 0.0, 'profit' => 0.0,
                ];
            }

            $map[$o->sku]['orders']++;
            $map[$o->sku]['units'] += ((int) ($o->qty ?? 0)) ?: 1;
            $map[$o->sku]['gross'] += $o->eco['gross'];
            $map[$o->sku]['profit'] += $o->eco['profit'];
        }

        $out = [];
        foreach ($map as $s) {
            $gross = Helpers::round2($s['gross']);
            $profit = Helpers::round2($s['profit']);

            $out[] = [
                'sku' => $s['sku'],
                'product_name' => $s['product_name'],
                'orders' => $s['orders'],
                'units' => $s['units'],
                'gross' => $gross,
                'profit' => $profit,
                'margin' => self::margin($profit, $gross),
                'share' => $totalGross > 0 ? Helpers::round2(($gross / $totalGross) * 100) : 0.0,
            ];
        }

        usort($out, static fn ($a, $b) => $b['profit'] <=> $a['profit']);

        return $out;
    }

    /** Where the orders came from — top 8 states by volume. */
    private static function states(array $rows): array
    {
        $map = [];

        foreach ($rows as $o) {
            if ($o->status === 'cancelled') {
                continue;
            }

            $state = trim((string) ($o->state ?? ''));
            if ($state === '') {
                continue; // a blank state is not a place; better absent than phantom
            }

            if (!isset($map[$state])) {
                $map[$state] = ['state' => $state, 'orders' => 0, 'gross' => 0.0];
            }

            $map[$state]['orders']++;
            $map[$state]['gross'] += $o->eco['gross'];
        }

        $out = array_values(array_map(static fn ($s) => [
            'state' => $s['state'],
            'orders' => $s['orders'],
            'gross' => Helpers::round2($s['gross']),
        ], $map));

        usort($out, static fn ($a, $b) => $b['orders'] <=> $a['orders']);

        return array_slice($out, 0, 8);
    }

    /**
     * How much of the book rides on a handful of SKUs.
     *
     * `top5_share` is the plain-language number the panel leads with. `hhi` is
     * the Herfindahl-Hirschman index on its standard 0-10,000 scale (the sum of
     * squared percentage shares): one SKU carrying everything scores 10,000,
     * a hundred equal SKUs score 100. Anything past 2,500 is the point where a
     * single delisting or stock-out becomes an existential problem.
     */
    private static function concentration(array $skuRows, float $totalGross): array
    {
        $count = count($skuRows);

        if ($totalGross <= 0 || $count === 0) {
            return ['top5_share' => 0.0, 'sku_count' => $count, 'hhi' => 0.0];
        }

        $byGross = $skuRows;
        usort($byGross, static fn ($a, $b) => $b['gross'] <=> $a['gross']);

        $top5 = 0.0;
        foreach (array_slice($byGross, 0, 5) as $s) {
            $top5 += $s['gross'];
        }

        $hhi = 0.0;
        foreach ($byGross as $s) {
            // A refunds-heavy SKU can post negative gross; squaring it would add
            // concentration where there is none, so only positive shares count.
            if ($s['gross'] > 0) {
                $share = ($s['gross'] / $totalGross) * 100;
                $hhi += $share * $share;
            }
        }

        return [
            'top5_share' => Helpers::round2(($top5 / $totalGross) * 100),
            'sku_count' => $count,
            'hhi' => Helpers::round2($hhi),
        ];
    }

    /**
     * The full insights payload for a workspace row.
     *
     * Two loads, one per window — the previous window only needs its seven
     * headline figures, but profit cannot be aggregated in SQL without
     * reimplementing the economics, so it is folded in PHP like the current one.
     */
    public static function report($ws, int $days): array
    {
        $feeRate = PnlService::feeRateOf($ws);
        ['range' => $range, 'prev_range' => $prevRange] = self::windows($days);

        $rows = PnlService::loadOrderEconomics($ws->id, $range, $feeRate);
        $prevRows = PnlService::loadOrderEconomics($ws->id, $prevRange, $feeRate);

        $current = self::totals($rows);
        $previous = self::totals($prevRows);

        $kpis = [];
        foreach (array_keys($current) as $key) {
            $kpis[$key] = [
                'value' => $current[$key],
                'prev' => $previous[$key],
                'delta' => self::delta((float) $current[$key], (float) $previous[$key]),
            ];
        }

        $skus = self::perSku($rows, (float) $current['gross']);

        // Worst is the same ranking read from the other end, so on a workspace
        // with fewer than ten selling SKUs a line can honestly appear in both.
        $worst = array_reverse(array_slice($skus, -5));

        return [
            'days' => $days,
            'range' => $range,
            'prev_range' => $prevRange,
            'kpis' => $kpis,
            'trend' => self::trend($rows, $range['from'], $range['to']),
            'top_skus' => array_slice($skus, 0, 5),
            'worst_skus' => $worst,
            'states' => self::states($rows),
            'concentration' => self::concentration($skus, (float) $current['gross']),
        ];
    }

    /** Every SKU in the window, richest first — the export's rows. */
    public static function skuTable($ws, int $days): array
    {
        $feeRate = PnlService::feeRateOf($ws);
        ['range' => $range] = self::windows($days);

        $rows = PnlService::loadOrderEconomics($ws->id, $range, $feeRate);
        $totals = self::totals($rows);

        return self::perSku($rows, (float) $totals['gross']);
    }
}

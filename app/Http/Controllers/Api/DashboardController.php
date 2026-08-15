<?php

namespace App\Http\Controllers\Api;

use App\Services\AlertService;
use App\Services\PnlService;
use App\Services\StockService;
use App\Support\Helpers;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The overview screen. Port of routes/dashboard.js.
 *
 * One request feeds the whole page: KPI band with period-over-period deltas,
 * the Leak Meter's waterfall, the daily trend, winners/losers by SKU, restock
 * suggestions and the alert list.
 */
class DashboardController extends ApiController
{
    /* GET /dashboard?days=30 */
    public function index(Request $request)
    {
        $days = min(365, max(7, (int) $request->query('days', 30) ?: 30));
        $from = Helpers::daysAgo($days);
        $prevFrom = Helpers::daysAgo($days * 2);

        $ws = $this->workspace($request);
        $wsId = $this->wsId($request);
        $feeRate = PnlService::feeRateOf($ws);

        $current = PnlService::summary($wsId, ['from' => $from], $feeRate);
        $previous = PnlService::summary($wsId, ['from' => $prevFrom, 'to' => $from], $feeRate);

        // null when the previous period was zero — the client hides the pill.
        $delta = static fn ($a, $b) => $b ? Helpers::round2((($a - $b) / abs($b)) * 100) : null;

        $skuRows = PnlService::bySku($wsId, ['from' => $from], $feeRate);

        $winners = array_slice(
            array_values(array_filter($skuRows, static fn ($s) => $s['profit'] > 0)),
            0,
            5
        );

        $losers = array_values(array_filter($skuRows, static fn ($s) => $s['profit'] < 0));
        usort($losers, static fn ($a, $b) => $a['profit'] <=> $b['profit']);
        $losers = array_slice($losers, 0, 5);

        $claims = DB::selectOne(
            "SELECT COALESCE(SUM(CASE WHEN status IN ('draft','filed','approved') THEN amount ELSE 0 END),0) AS at_stake,
                    COALESCE(SUM(CASE WHEN status = 'paid' THEN COALESCE(recovered, amount) ELSE 0 END),0) AS recovered,
                    SUM(CASE WHEN status IN ('draft','filed') THEN 1 ELSE 0 END) AS open_count
             FROM claims WHERE workspace_id = ?",
            [$wsId]
        );

        $returnsOpen = DB::selectOne(
            "SELECT SUM(CASE WHEN status = 'in_transit' THEN 1 ELSE 0 END) AS in_transit,
                    SUM(CASE WHEN status = 'missing' THEN 1 ELSE 0 END) AS missing
             FROM returns WHERE workspace_id = ?",
            [$wsId]
        );

        // `read` is a reserved word — backticked. Unread alerts sort first.
        $alerts = Num::rows(DB::select(
            'SELECT * FROM alerts WHERE workspace_id = ? ORDER BY `read` ASC, created_at DESC LIMIT 8',
            [$wsId]
        ), 'alerts');

        // Profit waterfall: gross → fees → cogs → packaging → losses recovered → net
        $waterfall = [
            ['label' => 'Gross sales', 'value' => $current['gross']],
            ['label' => 'Marketplace fees', 'value' => -$current['fees']],
            ['label' => 'Product cost', 'value' => -$current['cogs']],
            ['label' => 'Packaging', 'value' => -$current['packaging']],
            ['label' => 'Claims recovered', 'value' => $current['recovered']],
            ['label' => 'Net profit', 'value' => $current['profit'], 'net' => true],
        ];

        $lowStockCount = count(StockService::lowStockProducts($ws));
        $unreadAlerts = AlertService::unreadCount($wsId);
        $trendRows = PnlService::byDay($wsId, ['from' => $from], $feeRate);
        $restock = array_slice(StockService::restockSuggestions($ws), 0, 6);

        return response()->json([
            'days' => $days,
            'kpis' => [
                'orders' => ['value' => $current['orders'], 'delta' => $delta($current['orders'], $previous['orders'])],
                'settlement' => ['value' => $current['settlement'], 'delta' => $delta($current['settlement'], $previous['settlement'])],
                'profit' => [
                    'value' => $current['profit'],
                    'delta' => $delta($current['profit'], $previous['profit']),
                    'estimatedCount' => $current['estimatedCount'],
                ],
                'returnRate' => ['value' => $current['returnRate'], 'delta' => $delta($current['returnRate'], $previous['returnRate'])],
                'lowStock' => $lowStockCount,
                'openClaims' => (int) ($claims->open_count ?? 0),
                'claimsAtStake' => Helpers::round2($claims->at_stake),
                'claimsRecovered' => Helpers::round2($claims->recovered),
                'returnsInTransit' => (int) ($returnsOpen->in_transit ?? 0),
                'returnsMissing' => (int) ($returnsOpen->missing ?? 0),
                'unreadAlerts' => $unreadAlerts,
            ],
            'waterfall' => $waterfall,
            'trend' => array_map(static fn ($d) => [
                'date' => $d['date'],
                'orders' => $d['orders'],
                'settlement' => $d['settlement'],
                'profit' => $d['profit'],
            ], $trendRows),
            'winners' => $winners,
            'losers' => $losers,
            'restock' => $restock,
            'alerts' => $alerts,
        ]);
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\InsightResource;
use App\Services\InsightService;
use App\Support\Helpers;
use Illuminate\Http\Request;

/**
 * Seller insights — the overview page's "so what?".
 *
 * Read-only: one request answers the whole screen, the way /dashboard does, so
 * the KPI band, the trend, both SKU panels and the two risk panels are all
 * looking at the same load of the same window. Splitting them into separate
 * endpoints would let a slow tab render a delta from one window beside a chart
 * from another.
 *
 * `?days=` is clamped rather than rejected: it is a range switcher, and a
 * bookmarked URL carrying a stale value should show the seller their month, not
 * a validation error.
 */
class InsightController extends ApiController
{
    /* GET /insights?days=30 */
    public function index(Request $request)
    {
        $days = InsightService::days($request->query('days', 30));
        $report = InsightService::report($this->workspace($request), $days);

        // The rankings are the only listed rows on the page; everything else is
        // a scalar block, so the envelope is the payload itself as on /dashboard.
        $report['top_skus'] = InsightResource::collection($report['top_skus'])->resolve();
        $report['worst_skus'] = InsightResource::collection($report['worst_skus'])->resolve();

        return response()->json($report);
    }

    /* GET /insights/export — the full per-SKU table behind the panels */
    public function export(Request $request)
    {
        $days = InsightService::days($request->query('days', 30));
        $rows = InsightService::skuTable($this->workspace($request), $days);

        return Helpers::sendCSV('insights-by-sku.csv', Helpers::toCSV($rows, [
            ['key' => 'sku', 'label' => 'SKU'],
            ['key' => 'product_name', 'label' => 'Product'],
            ['key' => 'orders', 'label' => 'Orders'],
            ['key' => 'units', 'label' => 'Units'],
            ['key' => 'gross', 'label' => 'Gross'],
            ['key' => 'profit', 'label' => 'Profit'],
            ['key' => 'margin', 'label' => 'Margin %'],
            ['key' => 'share', 'label' => 'Share of gross %'],
        ]));
    }
}

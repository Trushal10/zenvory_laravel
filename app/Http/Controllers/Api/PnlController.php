<?php

namespace App\Http\Controllers\Api;

use App\Services\PnlService;
use App\Support\Helpers;
use Illuminate\Http\Request;

/**
 * Profit and loss. Port of routes/pnl.js.
 *
 * Every endpoint shares one range contract: `from` defaults to 30 days back,
 * `to` and `sku` are optional, and the range is echoed back in the response so
 * the client can label the period it is looking at.
 */
class PnlController extends ApiController
{
    /**
     * The response echoes `to`/`sku` even when unset, because the React client
     * read `range.to` off the payload. JSON null is what `undefined` serialised
     * to there, so nulls are what go out here.
     */
    private function range(Request $request): array
    {
        return [
            'from' => $request->query('from') ?: Helpers::daysAgo(30),
            'to' => $request->query('to') ?: null,
            'sku' => $request->query('sku') ?: null,
        ];
    }

    /* GET /pnl/summary */
    public function summary(Request $request)
    {
        $feeRate = PnlService::workspaceFeeRate($this->wsId($request));
        $range = $this->range($request);

        return response()->json([
            'range' => $range,
            'summary' => PnlService::summary($this->wsId($request), $range, $feeRate),
        ]);
    }

    /* GET /pnl/by-sku */
    public function bySku(Request $request)
    {
        $feeRate = PnlService::workspaceFeeRate($this->wsId($request));
        $range = $this->range($request);

        return response()->json([
            'range' => $range,
            'items' => PnlService::bySku($this->wsId($request), $range, $feeRate),
        ]);
    }

    /* GET /pnl/by-day */
    public function byDay(Request $request)
    {
        $feeRate = PnlService::workspaceFeeRate($this->wsId($request));
        $range = $this->range($request);

        return response()->json([
            'range' => $range,
            'items' => PnlService::byDay($this->wsId($request), $range, $feeRate),
        ]);
    }

    /* GET /pnl/export — order-level P&L */
    public function export(Request $request)
    {
        $feeRate = PnlService::workspaceFeeRate($this->wsId($request));
        $rows = PnlService::loadOrderEconomics($this->wsId($request), $this->range($request), $feeRate);

        return Helpers::sendCSV('profit-loss.csv', Helpers::toCSV($rows, [
            ['key' => 'sub_order_id', 'label' => 'Sub-order ID'],
            ['key' => 'order_date', 'label' => 'Order date'],
            ['key' => 'sku', 'label' => 'SKU'],
            ['key' => 'qty', 'label' => 'Qty'],
            ['key' => 'status', 'label' => 'Status'],
            ['label' => 'Gross', 'get' => static fn ($o) => $o->eco['gross']],
            ['label' => 'Settlement', 'get' => static fn ($o) => $o->eco['settlement'] ?? ''],
            ['label' => 'Fees', 'get' => static fn ($o) => $o->eco['fees']],
            ['label' => 'COGS', 'get' => static fn ($o) => $o->eco['cogs']],
            ['label' => 'Packaging', 'get' => static fn ($o) => $o->eco['packaging']],
            ['label' => 'Recovered', 'get' => static fn ($o) => $o->eco['recovered']],
            ['label' => 'Profit', 'get' => static fn ($o) => $o->eco['profit']],
            ['label' => 'Basis', 'get' => static fn ($o) => $o->eco['estimated'] ? 'estimated' : 'actual'],
        ]));
    }

    /* GET /pnl/by-sku/export */
    public function exportBySku(Request $request)
    {
        $feeRate = PnlService::workspaceFeeRate($this->wsId($request));
        $rows = PnlService::bySku($this->wsId($request), $this->range($request), $feeRate);

        return Helpers::sendCSV('pnl-by-sku.csv', Helpers::toCSV($rows, [
            ['key' => 'sku', 'label' => 'SKU'],
            ['key' => 'name', 'label' => 'Product'],
            ['key' => 'orders', 'label' => 'Orders'],
            ['key' => 'units', 'label' => 'Units'],
            ['key' => 'returns', 'label' => 'Returns'],
            ['key' => 'rto', 'label' => 'RTO'],
            ['key' => 'returnRate', 'label' => 'Return rate %'],
            ['key' => 'gross', 'label' => 'Gross'],
            ['key' => 'settlement', 'label' => 'Settlement'],
            ['key' => 'fees', 'label' => 'Fees'],
            ['key' => 'cogs', 'label' => 'COGS'],
            ['key' => 'packaging', 'label' => 'Packaging'],
            ['key' => 'recovered', 'label' => 'Recovered'],
            ['key' => 'profit', 'label' => 'Profit'],
            ['key' => 'marginPct', 'label' => 'Margin %'],
        ]));
    }
}

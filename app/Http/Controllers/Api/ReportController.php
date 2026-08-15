<?php

namespace App\Http\Controllers\Api;

/**
 * The export catalogue. Port of routes/reports.js.
 *
 * Each entry names an export that its own module actually serves; the Reports
 * page renders one parameter input per `params` entry and then downloads from
 * `path` with the session's bearer token.
 */
class ReportController extends ApiController
{
    /* GET /reports */
    public function index()
    {
        return response()->json([
            'items' => [
                ['key' => 'orders', 'title' => 'Orders', 'path' => '/api/v1/orders/export', 'params' => ['from', 'to', 'status', 'payment', 'sku', 'q'], 'desc' => 'Every order line with status, settlement, and per-order profit.'],
                ['key' => 'pnl', 'title' => 'Profit & loss (per order)', 'path' => '/api/v1/pnl/export', 'params' => ['from', 'to', 'sku'], 'desc' => 'Order-level economics: gross, fees, COGS, packaging, recovered, profit.'],
                ['key' => 'pnl_sku', 'title' => 'Profit & loss (per SKU)', 'path' => '/api/v1/pnl/by-sku/export', 'params' => ['from', 'to'], 'desc' => 'SKU totals with return rate and margin.'],
                ['key' => 'returns', 'title' => 'Returns & RTO', 'path' => '/api/v1/returns/export', 'params' => ['from', 'to', 'status', 'type', 'q'], 'desc' => 'Return lifecycle with AWB, expected vs received dates, restock flag.'],
                ['key' => 'claims', 'title' => 'Claims', 'path' => '/api/v1/claims/export', 'params' => ['status', 'type', 'q'], 'desc' => 'Recovery pipeline with amounts, deadlines, and outcomes.'],
                ['key' => 'inventory', 'title' => 'Inventory', 'path' => '/api/v1/products/export', 'params' => ['status', 'stock', 'q'], 'desc' => 'SKU master with stock, costs, barcodes, and batches.'],
                ['key' => 'jobworks', 'title' => 'Job works', 'path' => '/api/v1/jobworks/export', 'params' => ['status', 'q'], 'desc' => 'Vendor jobs with sent/received quantities and job cost.'],
            ],
        ]);
    }
}

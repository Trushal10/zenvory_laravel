<?php

namespace App\Services;

use App\Support\Helpers;
use App\Support\Num;
use Illuminate\Support\Facades\DB;

/**
 * The stock ledger. Port of services/stock.js.
 *
 * products.stock_qty is never written on its own: move() inserts a movement row
 * and applies the same signed delta to the product in one pair of statements.
 * When it is called from inside a transaction (the importer's commit) both
 * statements join that transaction automatically, because Laravel's connection
 * routes every query on the current connection through the open transaction —
 * the same guarantee connection.js got from AsyncLocalStorage.
 */
class StockService
{
    /** Apply a stock movement (signed qty) and keep products.stock_qty in sync. */
    public static function move(
        string $wsId,
        string $productId,
        string $type,
        int $qty,
        array $opts = []
    ): ?string {
        if ($qty === 0) {
            return null;
        }

        $id = Helpers::uid('mov');

        DB::insert(
            'INSERT INTO stock_movements (id, workspace_id, product_id, type, qty, ref, note, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $wsId, $productId, $type, $qty, $opts['ref'] ?? null, $opts['note'] ?? null, $opts['userId'] ?? null]
        );

        DB::update('UPDATE products SET stock_qty = stock_qty + ? WHERE id = ?', [$qty, $productId]);

        return $id;
    }

    /** Active products at or below their reorder point (or the workspace default). */
    public static function lowStockProducts($ws): array
    {
        $rows = DB::select(
            "SELECT * FROM products
             WHERE workspace_id = ? AND status = 'active'
               AND stock_qty <= COALESCE(reorder_point, ?)",
            [$ws->id, $ws->low_stock_default]
        );

        return Num::rows($rows, 'products');
    }

    /** 30-day sales velocity per product id (units on lines that consumed stock). */
    public static function velocityMap(string $wsId, int $days = 30): array
    {
        $rows = DB::select(
            "SELECT product_id, SUM(qty) AS units FROM orders
             WHERE workspace_id = ? AND product_id IS NOT NULL
               AND status IN ('shipped','delivered','exchange','return','rto')
               AND order_date >= ?
             GROUP BY product_id",
            [$wsId, Helpers::daysAgo($days)]
        );

        $map = [];
        foreach ($rows as $r) {
            $map[$r->product_id] = Helpers::round2(((float) $r->units) / $days);
        }

        return $map;
    }

    /** Suggest restock quantities to reach the workspace's cover-days target. */
    public static function restockSuggestions($ws): array
    {
        $vel = self::velocityMap($ws->id);

        $products = Num::rows(
            DB::select("SELECT * FROM products WHERE workspace_id = ? AND status = 'active'", [$ws->id]),
            'products'
        );

        $out = [];
        foreach ($products as $p) {
            $v = $vel[$p->id] ?? 0;
            if ($v <= 0) {
                continue;
            }

            $cover = Helpers::round2($p->stock_qty / $v);
            if ($cover < $ws->cover_days_target) {
                $out[] = [
                    'product_id' => $p->id,
                    'sku' => $p->sku,
                    'name' => $p->name,
                    'stock_qty' => $p->stock_qty,
                    'daily_velocity' => $v,
                    'days_cover' => $cover,
                    'suggested_qty' => max(0, (int) ceil($v * $ws->cover_days_target - $p->stock_qty)),
                ];
            }
        }

        usort($out, static fn ($a, $b) => $a['days_cover'] <=> $b['days_cover']);

        return $out;
    }
}

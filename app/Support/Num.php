<?php

namespace App\Support;

/**
 * Numeric typing for raw query rows.
 *
 * mysql2 was configured with `decimalNumbers: true`, so every DECIMAL column
 * reached the client as a JSON number. PHP's mysqlnd driver always hands
 * DECIMAL back as a *string* — it will not risk the precision loss — so without
 * this pass `settlement_amount` would ship as "412.00" instead of 412 and every
 * numeric comparison in the Vue client (`value < 0` on the Money component,
 * chart domains, sort predicates) would be doing string work.
 *
 * INT/TINYINT/DOUBLE already arrive natively typed because the PDO connection
 * runs with ATTR_EMULATE_PREPARES => false (see config/database.php); they are
 * listed anyway so a row that came through a driver that did stringify them is
 * still corrected, and so this file doubles as the schema's numeric map.
 *
 * Anything not named here — ids, dates, free text — is passed through
 * untouched. NULL always stays NULL: a missing settlement is not zero.
 */
class Num
{
    /** table => [column => 'int' | 'float'] */
    private const COLUMNS = [
        'workspaces' => [
            'sku_limit' => 'int', 'setup_completed' => 'int', 'setup_step' => 'int',
            'est_fee_rate' => 'float', 'low_stock_default' => 'int',
            'return_window_days' => 'int', 'claim_window_days' => 'int',
            'settle_wait_days' => 'int', 'cover_days_target' => 'int',
        ],
        'products' => [
            'cost_price' => 'float', 'packaging_cost' => 'float', 'gst_rate' => 'float',
            'stock_qty' => 'int', 'reorder_point' => 'int', 'auto_created' => 'int',
            'sold_30d' => 'int',
        ],
        'orders' => [
            'qty' => 'int', 'selling_price' => 'float', 'settlement_amount' => 'float',
            'fees_total' => 'float', 'stock_applied' => 'int',
            // joined/derived columns used by the order + P&L queries
            'cost_price' => 'float', 'packaging_cost' => 'float',
            '_restocked' => 'int', '_claim_paid' => 'float',
        ],
        'returns' => [
            'qty' => 'int', 'condition_ok' => 'int', 'restocked' => 'int',
            'matched' => 'int', 'days_over' => 'int', 'selling_price' => 'float',
        ],
        'claims' => [
            'amount' => 'float', 'recovered' => 'float',
        ],
        'jobworks' => [
            'qty_sent' => 'int', 'qty_received' => 'int', 'rate' => 'float',
        ],
        'alerts' => [
            'read' => 'int',
        ],
        'stock_movements' => [
            'qty' => 'int',
        ],
        'uploads' => [
            'rows_total' => 'int', 'rows_imported' => 'int', 'rows_updated' => 'int',
            'rows_failed' => 'int',
        ],
        'tasks' => [
            // joined/derived: the board counts open work per column
            'overdue' => 'int',
        ],
        'bank_payouts' => [
            'amount' => 'float', 'matched_amount' => 'float', 'variance' => 'float',
            'matched_count' => 'int',
        ],
        'catalogs' => [
            'price' => 'float', 'image_count' => 'int',
            // derived by the list query
            'variant_count' => 'int', 'linked_count' => 'int', 'quality' => 'int',
        ],
        'catalog_variants' => [
            'price' => 'float',
        ],
        'sku_mappings' => [
            'seen_count' => 'int', 'orders_filled' => 'int',
            // derived by the scan: 0-100 similarity against the suggested product
            'score' => 'int',
        ],
    ];

    /** Cast one row (stdClass or array) against a table's numeric map. */
    public static function row($row, string $table)
    {
        if ($row === null) {
            return null;
        }

        $map = self::COLUMNS[$table] ?? [];
        $isArray = is_array($row);
        $out = $isArray ? $row : (array) $row;

        foreach ($map as $column => $type) {
            if (!array_key_exists($column, $out) || $out[$column] === null) {
                continue;
            }
            $out[$column] = $type === 'int' ? (int) $out[$column] : (float) $out[$column];
        }

        return $isArray ? $out : (object) $out;
    }

    /** Cast a list of rows. */
    public static function rows(array $rows, string $table): array
    {
        return array_map(static fn ($r) => self::row($r, $table), $rows);
    }

    /** Cast a bare value to int, treating null/'' as 0 (COUNT(*) results). */
    public static function int($v): int
    {
        return (int) ($v ?? 0);
    }

    /** Cast a bare value to float, keeping null as null. */
    public static function float($v): ?float
    {
        return $v === null ? null : (float) $v;
    }
}

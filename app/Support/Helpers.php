<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Port of the Express build's src/utils/helpers.js.
 *
 * Every function here has to behave exactly as its JavaScript twin did, because
 * the values they produce end up in the database, in JSON responses and in CSV
 * exports that the client parses. Two of them are subtler than they look:
 *
 *   now()      — UTC, 'YYYY-MM-DD HH:MM:SS'. The database connection is pinned
 *                to '+00:00' (see config/database.php) so CURRENT_TIMESTAMP
 *                defaults land on the same clock, exactly as they did under
 *                SQLite's datetime('now') and then mysql2.
 *   round2()   — JavaScript's Math.round() rounds half toward +Infinity
 *                (Math.round(-2.5) === -2), while PHP's round() rounds half
 *                away from zero (round(-2.5) === -3.0). Money can be negative
 *                here (settlement_amount on an RTO), so the JS rule is
 *                reproduced with floor(n + 0.5) rather than delegating.
 */
class Helpers
{
    /** uid('ord') -> "ord_9RtQ7fKxA2mB". 9 random bytes, base64url, like randomBytes(9). */
    public static function uid(string $prefix = ''): string
    {
        $raw = random_bytes(9);
        $b64 = rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');

        return ($prefix !== '' ? $prefix . '_' : '') . $b64;
    }

    /** Current UTC timestamp as 'YYYY-MM-DD HH:MM:SS'. */
    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    /** The date n days before today, UTC, as 'YYYY-MM-DD'. */
    public static function daysAgo(int $n): string
    {
        return gmdate('Y-m-d', time() - ($n * 86400));
    }

    /**
     * $dateStr + $n days, as 'YYYY-MM-DD'. A null/empty date means "from now".
     * Accepts both 'YYYY-MM-DD' and 'YYYY-MM-DD HH:MM:SS'; anything unparseable
     * falls back to now, which is what `new Date(garbage)` guarded against.
     */
    public static function addDays(?string $dateStr, int $n): string
    {
        $base = time();
        if ($dateStr !== null && trim($dateStr) !== '') {
            $parsed = strtotime(substr(trim($dateStr), 0, 19) . ' UTC');
            if ($parsed !== false) {
                $base = $parsed;
            }
        }

        return gmdate('Y-m-d', $base + ($n * 86400));
    }

    /** Two-decimal rounding with JavaScript's Math.round semantics. */
    public static function round2($n): float
    {
        $v = is_numeric($n) ? (float) $n : 0.0;

        return floor($v * 100 + 0.5) / 100;
    }

    /** Comma-separated column (workspaces.marketplaces) -> trimmed array. */
    public static function splitCsvList($value): array
    {
        return array_values(array_filter(
            array_map('trim', explode(',', (string) ($value ?? ''))),
            static fn ($v) => $v !== ''
        ));
    }

    /**
     * Parse list-query params: page, limit, sort, dir, q.
     * The sort key is stripped to [A-Za-z_] here and then checked against an
     * allow-list in every caller, so it can never reach SQL unvalidated.
     */
    public static function listParams(Request $request, string $defaultSort = 'created_at', int $maxLimit = 200): array
    {
        $page = max(1, (int) $request->query('page', 1) ?: 1);
        $limit = min($maxLimit, max(1, (int) $request->query('limit', 25) ?: 25));
        $sort = preg_replace('/[^a-z_]/i', '', (string) $request->query('sort', $defaultSort));
        $dir = strtolower((string) $request->query('dir', 'desc')) === 'asc' ? 'ASC' : 'DESC';
        $q = trim((string) $request->query('q', ''));

        return [
            'page' => $page,
            'limit' => $limit,
            'offset' => ($page - 1) * $limit,
            'sort' => $sort === '' ? $defaultSort : $sort,
            'dir' => $dir,
            'q' => $q,
        ];
    }

    /** Escape one CSV cell, quoting only when the value needs it. */
    private static function cell($v): string
    {
        if ($v === null) {
            return '';
        }
        if (is_bool($v)) {
            $v = $v ? '1' : '0';
        }
        $s = (string) $v;

        return preg_match('/["\n,]/', $s) ? '"' . str_replace('"', '""', $s) . '"' : $s;
    }

    /**
     * Rows -> CSV text.
     * $columns is a list of ['key' => 'sku', 'label' => 'SKU'] or
     * ['label' => 'Profit', 'get' => fn ($row) => ...].
     */
    public static function toCSV(array $rows, array $columns): string
    {
        $header = implode(',', array_map(static fn ($c) => self::cell($c['label']), $columns));

        $body = array_map(static function ($row) use ($columns) {
            $cells = array_map(static function ($c) use ($row) {
                if (isset($c['get']) && is_callable($c['get'])) {
                    return self::cell(($c['get'])($row));
                }
                $key = $c['key'] ?? '';

                return self::cell(is_array($row) ? ($row[$key] ?? null) : ($row->{$key} ?? null));
            }, $columns);

            return implode(',', $cells);
        }, $rows);

        return implode("\n", array_merge([$header], $body));
    }

    /** Send CSV text as a download with the filename the client expects. */
    public static function sendCSV(string $filename, string $csv): Response
    {
        return new Response($csv, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /** Does this role hold this permission? Mirrors config.js's can(). */
    public static function can(?string $role, string $perm): bool
    {
        $matrix = config('zenvory.permissions');

        return in_array($perm, $matrix[$role] ?? [], true);
    }
}

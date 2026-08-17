<?php

namespace App\Services;

use App\Exceptions\ApiError;
use App\Support\Helpers;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * The Import Center pipeline: parse -> auto-map -> normalise -> stage -> commit.
 * Port of services/importer.js.
 *
 * Nothing touches the ledger until commit, and commit runs in one transaction,
 * so a file either lands whole or not at all.
 */
class ImporterService
{
    /* ------------------------------------------------------------------ *
     *  Column dictionaries — header synonyms seen across marketplace
     *  exports (Meesho order/payment/return sheets and similar formats).
     *  Matching is case/space/punctuation-insensitive.
     * ------------------------------------------------------------------ */
    private const DICTIONARIES = [
        'orders' => [
            'sub_order_id' => ['suborderno', 'suborderid', 'subordernum', 'suborder', 'orderid', 'orderno'],
            'order_date' => ['orderdate', 'createdon', 'date', 'orderedon'],
            'sku' => ['sku', 'skuid', 'skucode', 'sellersku', 'variationsku'],
            'product_name' => ['productname', 'itemname', 'name', 'title'],
            'qty' => ['quantity', 'qty', 'units', 'itemquantity'],
            'size' => ['size', 'variation', 'variant'],
            'state' => ['customerstate', 'state', 'shippingstate', 'buyerstate'],
            'status' => ['reasonforcreditentry', 'orderstatus', 'status', 'suborderstatus', 'livestatus'],
            'selling_price' => ['supplierlistedprice', 'listingprice', 'sellingprice', 'price', 'listedpriceinclgstcommission', 'supplierlistedpriceinclgstcommission'],
        ],
        'payments' => [
            'sub_order_id' => ['suborderno', 'suborderid', 'orderid', 'orderno', 'suborder'],
            'settlement_date' => ['paymentdate', 'settlementdate', 'payoutdate', 'date'],
            'settlement_amount' => ['finalsettlementamount', 'settlementamount', 'netamount', 'payoutamount', 'amount', 'totalsettlement'],
            /**
             * TOTAL fees only — never a single fee line.
             *
             * `meeshocommissionincltaxes` and `commission` used to be here, and on
             * a live Meesho payment sheet `commission` substring-matched
             * "Meesho Commission Percentage" before it ever reached
             * "Meesho Commission (Incl. GST)" — so fees_total was set to a
             * PERCENTAGE like 12.5 and every profit figure behind it was wrong.
             *
             * Removing them is the fix rather than reordering them, because even
             * the correct commission column is one deduction out of a dozen: that
             * sheet spreads fees across fixed fee, warehousing, return premium,
             * shipping, return shipping, support-service charges and waivers, with
             * no column totalling them. With fees_total absent, orderEconomics()
             * derives fees as `gross − settlement`, which captures all of it.
             * A single line item masquerading as the total understates fees badly.
             */
            'fees_total' => ['totalfees', 'totaldeductions', 'fees', 'deductions'],
            'status' => ['orderstatus', 'liveorderstatus', 'status'],
        ],
        'returns' => [
            'sub_order_id' => ['suborderno', 'suborderid', 'orderid', 'orderno', 'suborder'],
            'return_type' => ['returntype', 'type', 'returncategory'],
            'reason' => ['returnreason', 'reason', 'detailedreason', 'subreason'],
            'awb' => ['awb', 'awbno', 'awbnumber', 'trackingid', 'trackingnumber', 'courierawb'],
            'initiated_date' => ['returncreateddate', 'initiateddate', 'createddate', 'returndate', 'date'],
            'expected_date' => ['expecteddeliverydate', 'expecteddate', 'edd', 'returnexpecteddate'],
            'sku' => ['sku', 'skuid', 'skucode', 'sellersku'],
            'qty' => ['quantity', 'qty', 'units', 'returnqty'],
            'status' => ['returnstatus', 'status', 'deliverystatus', 'trackingstatus'],
        ],
    ];

    private const REQUIRED = [
        'orders' => ['sub_order_id', 'sku'],
        'payments' => ['sub_order_id', 'settlement_amount'],
        'returns' => ['sub_order_id'],
    ];

    /**
     * How many rows down to hunt for the header row.
     *
     * A live Meesho payment sheet needs 2 (banners on row 1, headers on row 2).
     * Eight leaves room for a wordier preamble without ever reaching far enough
     * to mistake a data row for a header on a small file.
     */
    private const HEADER_SEARCH_ROWS = 8;

    /* ------------------------------------------------------------------ *
     *  Column limits.
     *
     *  SQLite stored TEXT unbounded and REAL without a range, so any CSV cell
     *  imported. MySQL runs STRICT_TRANS_TABLES: an oversized cell raises
     *  ER_DATA_TOO_LONG (1406) and an out-of-range DECIMAL raises
     *  ER_WARN_DATA_OUT_OF_RANGE (1264). commit() wraps the whole row loop in
     *  one transaction, so either error rolls the ENTIRE import back — every
     *  good row in the file discarded and the endpoint answering 500.
     *
     *  Values are therefore bounded here, at the same per-row stage that already
     *  reports bad rows with line numbers: over-long text degrades to a truncated
     *  value, an unusable number becomes a row error. One bad cell can no longer
     *  take the file down with it.
     * ------------------------------------------------------------------ */
    private const MAX = [
        'sub_order_id' => 128,   // orders/returns.sub_order_id VARCHAR(128) — indexed
        'sku' => 128,            // orders/returns/products.sku VARCHAR(128) — indexed
        'product_name' => 512,   // orders.product_name is TEXT, but ensureProduct()
                                 // copies it into products.name VARCHAR(512)
        'size' => 64,            // orders.size VARCHAR(64)
        'state' => 64,           // orders.state VARCHAR(64)
        'awb' => 64,             // returns.awb VARCHAR(64)
        'reason' => 16000,       // returns.reason is TEXT (65535 BYTES); 16000 chars
                                 // is under that even if every character is 4 bytes
        'qty' => 2147483647,     // INT
    ];

    /** DECIMAL(12,2) — the widest value the money columns can hold. */
    private const MONEY_MAX = 9999999999.99;

    private const STOCK_CONSUMING = ['shipped', 'delivered', 'exchange', 'return', 'rto'];

    /* ---------------- normalisers ---------------- */

    private static function norm($s): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower((string) ($s ?? '')));
    }

    private static function normOrderStatus($raw): string
    {
        $s = self::norm($raw);
        if ($s === '') {
            return 'shipped';
        }
        if (str_contains($s, 'cancel')) {
            return 'cancelled';
        }
        if (str_contains($s, 'rto')) {
            return 'rto';
        }
        if (str_contains($s, 'exchange')) {
            return 'exchange';
        }
        if (str_contains($s, 'return') || str_contains($s, 'refund')) {
            return 'return';
        }
        if (str_contains($s, 'deliver')) {
            return 'delivered';
        }
        if (str_contains($s, 'ship') || str_contains($s, 'transit') || str_contains($s, 'dispatch')) {
            return 'shipped';
        }

        return 'shipped';
    }

    private static function normReturnType($raw): string
    {
        $s = self::norm($raw);

        return (str_contains($s, 'rto') || str_contains($s, 'courier')) ? 'rto' : 'customer';
    }

    private static function normReturnStatus($raw): string
    {
        $s = self::norm($raw);
        if (str_contains($s, 'deliver') || str_contains($s, 'received') || str_contains($s, 'completed')) {
            return 'received';
        }
        if (str_contains($s, 'lost') || str_contains($s, 'missing')) {
            return 'missing';
        }

        return 'in_transit';
    }

    /** Dates: Excel serials, dd/mm/yyyy, and anything strtotime understands. */
    private static function parseDate($v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }

        if (is_int($v) || is_float($v)) {
            // Excel serial date: days since 1899-12-30, so 25569 is the epoch.
            $ts = (int) round(((float) $v - 25569) * 86400);

            return gmdate('Y-m-d', $ts);
        }

        $s = trim((string) $v);
        if ($s === '') {
            return null;
        }

        if (preg_match('#^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{2,4})#', $s, $m)) {
            [, $d, $mo, $y] = $m;
            $yy = strlen($y) === 2 ? '20' . $y : $y;

            return sprintf('%s-%02d-%02d', $yy, (int) $mo, (int) $d);
        }

        $ts = strtotime($s);

        return $ts === false ? null : gmdate('Y-m-d', $ts);
    }

    /** Numbers, tolerating rupee glyphs, commas and stray whitespace. */
    private static function parseNum($v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }

        $s = preg_replace('/[₹,\s]/u', '', (string) $v);
        if ($s === '' || !is_numeric($s)) {
            return null;
        }

        return (float) $s;
    }

    private static function moneyOk(?float $n): bool
    {
        return $n === null || abs($n) <= self::MONEY_MAX;
    }

    /** Trim, clamp to the destination column's width, and map '' to null. */
    private static function text($v, int $max): ?string
    {
        $s = trim((string) ($v ?? ''));

        return $s !== '' ? mb_substr($s, 0, $max) : null;
    }

    /* ---------------- file parsing ---------------- */

    /**
     * Read an uploaded file into [headers, rows] where each row is an
     * associative array keyed by header — the shape Papa.parse({header:true})
     * and XLSX.utils.sheet_to_json both produced.
     */
    public static function parseFile(string $contents, string $filename, string $kind = ''): array
    {
        $lower = strtolower($filename);

        if (str_ends_with($lower, '.xlsx') || str_ends_with($lower, '.xls')) {
            return self::parseSpreadsheet($contents, $kind);
        }

        return self::parseCsv($contents, $kind);
    }

    /**
     * How well a candidate header row maps for this report kind.
     *
     * Returns the number of REQUIRED fields the row satisfies, or -1 when the
     * kind is unknown so callers fall back to "first non-empty row". Counting
     * required fields rather than all mapped ones is what makes the choice
     * decisive: on a Meesho payment sheet the banner row above the headers maps
     * nothing at all, while the header row maps every required field.
     */
    private static function headerScore(string $kind, array $cells): int
    {
        if (!isset(self::DICTIONARIES[$kind])) {
            return -1;
        }

        $headers = array_map(static fn ($c) => trim((string) $c), $cells);
        if (!array_filter($headers, static fn ($h) => $h !== '')) {
            return 0;
        }

        ['mapping' => $mapping] = self::autoMap($kind, $headers);

        $hits = 0;
        foreach (self::REQUIRED[$kind] as $field) {
            if (isset($mapping[$field])) {
                $hits++;
            }
        }

        return $hits;
    }

    /**
     * Find the row the headers are actually on.
     *
     * Marketplace exports do not reliably put headers on line 1. A live Meesho
     * "Order Payments" sheet opens with a row of merged group banners — "Order
     * Related Details", "Payment Details", "Revenue Details" — and puts the real
     * headers on row 2, with a formula legend ("A", "B", "(B + C + G + …)") on
     * row 3 underneath them. Reading row 1 as the header row produced
     * "Couldn't find required column(s): sub_order_id, settlement_amount" on a
     * file that contains both.
     *
     * So the first rows are scored against the dictionary and the best one wins,
     * rather than the first one being trusted. Ties go to the earliest row: a
     * later row that maps equally well is data that happens to look like a
     * header, and skipping real rows is worse than including a junk one — the
     * junk one is caught by row validation and reported with its line number.
     *
     * Only the first few rows are considered. A header row further down than
     * that is not a preamble, it is a different file.
     */
    private static function findHeaderRow(string $kind, array $matrix): int
    {
        $limit = min(self::HEADER_SEARCH_ROWS, count($matrix));

        $bestRow = null;
        $bestScore = 0;

        for ($i = 0; $i < $limit; $i++) {
            $score = self::headerScore($kind, $matrix[$i]);

            // Unknown kind: no dictionary to score against, so take the first
            // row that has any content at all.
            if ($score === -1) {
                if (array_filter($matrix[$i], static fn ($c) => trim((string) $c) !== '')) {
                    return $i;
                }
                continue;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestRow = $i;
            }
        }

        if ($bestRow !== null) {
            return $bestRow;
        }

        // Nothing mapped anywhere in the search window. Fall back to the first
        // row with content so autoMap() can raise its own "missing column(s)"
        // error listing the headers it actually found — which is the message
        // that tells the seller what is wrong with their file.
        foreach ($matrix as $i => $cells) {
            if ($i >= $limit) {
                break;
            }
            if (array_filter($cells, static fn ($c) => trim((string) $c) !== '')) {
                return $i;
            }
        }

        return 0;
    }

    private static function parseCsv(string $contents, string $kind = ''): array
    {
        // A real stream, not str_getcsv per line: only fgetcsv handles a quoted
        // field containing a newline, which marketplace exports do produce in
        // product titles and return reasons.
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, self::stripBom($contents));
        rewind($handle);

        $matrix = [];

        while (($cells = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            // skipEmptyLines: a line that parsed to a single empty cell is blank.
            if ($cells === [null] || (count($cells) === 1 && trim((string) $cells[0]) === '')) {
                continue;
            }

            $matrix[] = $cells;
        }

        fclose($handle);

        if (!$matrix) {
            throw new ApiError(400, 'Could not read this file as CSV');
        }

        // The same header hunt the spreadsheet path does. A CSV exported from the
        // same marketplace panel carries the same preamble rows.
        return self::splitHeaderAndRows($kind, $matrix);
    }

    /**
     * Turn a raw matrix into [headers, associative rows], finding the header row
     * first and discarding whatever sat above it.
     *
     * Shared by both readers so a .csv and a .xlsx of the same export are read
     * identically — a file that imports as one and fails as the other is the kind
     * of difference nobody can debug from the outside.
     */
    private static function splitHeaderAndRows(string $kind, array $matrix): array
    {
        $matrix = array_values($matrix);
        $at = self::findHeaderRow($kind, $matrix);

        /* The 1-based line the first DATA row sits on, carried out so row errors
           can name the line the seller will find when they open the file. With a
           header on row 1 this is 2, which is what the old hardcoded `$i + 2`
           assumed; with a Meesho payment sheet's banner row above the headers it
           is 3, and reporting 2 would send them to the header row itself. */
        $firstDataLine = $at + 2;

        $headers = array_map(static fn ($h) => trim((string) $h), $matrix[$at] ?? []);
        $rows = [];

        foreach (array_slice($matrix, $at + 1) as $cells) {
            $row = [];
            foreach ($headers as $i => $h) {
                // Duplicate header names do occur — a Meesho payment sheet lists
                // "Fixed Fee (Incl. GST)" twice. Keyed by name, the later column
                // wins; neither is a field this importer reads, so the collision
                // is recorded here rather than worked around.
                $value = $cells[$i] ?? '';
                $row[$h] = $value === null ? '' : $value;
            }
            $rows[] = $row;
        }

        return [$headers, $rows, $firstDataLine];
    }

    /**
     * Read a workbook into [headers, rows].
     *
     * Picks the SHEET as well as the header row. A live Meesho payment workbook
     * ships four sheets — "Order Payments", "Ads Cost", "Referral Payments",
     * "Compensation and Recovery" — and `getSheet(0)` only worked because the one
     * that matters happens to come first. It is not guaranteed to, and three of
     * the four have their own headers that map nothing, so the sheet is chosen by
     * how well it maps rather than by position.
     */
    private static function parseSpreadsheet(string $contents, string $kind = ''): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'zvimp');
        file_put_contents($tmp, $contents);

        try {
            $reader = IOFactory::createReaderForFile($tmp);
            $reader->setReadDataOnly(true);
            $book = $reader->load($tmp);

            $best = null;      // [headers, rows]
            $bestScore = -1;

            foreach (range(0, $book->getSheetCount() - 1) as $index) {
                // formatData = false, so dates arrive as Excel serial numbers and
                // parseDate()'s numeric branch handles them — the same thing the
                // `xlsx` package did without cellDates.
                $matrix = $book->getSheet($index)->toArray(null, true, false, false);
                if (!$matrix) {
                    continue;
                }

                $at = self::findHeaderRow($kind, $matrix);
                $score = self::headerScore($kind, $matrix[$at] ?? []);

                // No dictionary to score against: keep the original behaviour and
                // read the first sheet that has anything in it.
                if ($score === -1) {
                    return self::splitHeaderAndRows($kind, $matrix);
                }

                // Strictly greater, so the earliest sheet wins a tie — the export
                // leads with the sheet it is about.
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = self::splitHeaderAndRows($kind, $matrix);
                }
            }
        } finally {
            @unlink($tmp);
        }

        return $best ?? [[], [], 2];
    }

    private static function stripBom(string $s): string
    {
        return str_starts_with($s, "\xEF\xBB\xBF") ? substr($s, 3) : $s;
    }

    /* ---------------- mapping ---------------- */

    /** Map raw headers -> canonical fields using the dictionary for this kind. */
    public static function autoMap(string $kind, array $headers): array
    {
        $dict = self::DICTIONARIES[$kind] ?? null;
        if (!$dict) {
            throw new ApiError(400, "Unknown report kind \"{$kind}\"");
        }

        $normalized = array_map(static fn ($h) => ['raw' => $h, 'key' => self::norm($h)], $headers);
        $mapping = [];

        foreach ($dict as $field => $synonyms) {
            foreach ($synonyms as $syn) {
                $hit = null;
                // Exact header match wins over a substring match, so
                // "sku" never loses to "variationsku" when both are present.
                foreach ($normalized as $h) {
                    if ($h['key'] === $syn) {
                        $hit = $h;
                        break;
                    }
                }
                if (!$hit) {
                    foreach ($normalized as $h) {
                        if ($syn !== '' && str_contains($h['key'], $syn)) {
                            $hit = $h;
                            break;
                        }
                    }
                }
                if ($hit) {
                    $mapping[$field] = $hit['raw'];
                    break;
                }
            }
        }

        $missing = array_values(array_filter(
            self::REQUIRED[$kind],
            static fn ($f) => !isset($mapping[$f])
        ));

        return ['mapping' => $mapping, 'missing' => $missing];
    }

    /* ---------------- normalisation ---------------- */

    /** Normalise raw rows using a mapping; collect row-level issues by line. */
    public static function normalizeRows(string $kind, array $rows, array $mapping, int $firstDataLine = 2): array
    {
        $out = [];
        $errors = [];

        foreach ($rows as $i => $raw) {
            $get = static fn (string $f) => isset($mapping[$f]) ? ($raw[$mapping[$f]] ?? null) : null;
            // Absolute line in the uploaded file, so an error points at the row
            // the seller will actually find when they open it.
            $line = $i + $firstDataLine;

            $subId = self::text($get('sub_order_id'), self::MAX['sub_order_id']);
            if ($subId === null) {
                $errors[] = ['line' => $line, 'error' => 'Missing sub-order id'];
                continue;
            }

            if ($kind === 'orders') {
                $sku = self::text($get('sku'), self::MAX['sku']);
                if ($sku === null) {
                    $errors[] = ['line' => $line, 'error' => "No SKU on {$subId}"];
                    continue;
                }

                $price = Helpers::round2(self::parseNum($get('selling_price')) ?: 0);
                if (!self::moneyOk($price)) {
                    $errors[] = ['line' => $line, 'error' => "Selling price out of range on {$subId}"];
                    continue;
                }

                $out[] = [
                    'sub_order_id' => $subId,
                    'sku' => $sku,
                    'order_date' => self::parseDate($get('order_date')),
                    'product_name' => self::text($get('product_name'), self::MAX['product_name']),
                    'qty' => min(self::MAX['qty'], max(1, (int) round(self::parseNum($get('qty')) ?: 1))),
                    'size' => self::text($get('size'), self::MAX['size']),
                    'state' => self::text($get('state'), self::MAX['state']),
                    'status' => self::normOrderStatus($get('status')),
                    'selling_price' => $price,
                ];
            } elseif ($kind === 'payments') {
                $amt = self::parseNum($get('settlement_amount'));
                if ($amt === null) {
                    $errors[] = ['line' => $line, 'error' => "No settlement amount on {$subId}"];
                    continue;
                }
                if (!self::moneyOk($amt)) {
                    $errors[] = ['line' => $line, 'error' => "Settlement amount out of range on {$subId}"];
                    continue;
                }

                // fees_total is optional: when it is unusable, drop it and let
                // orderEconomics() fall back to gross − settlement, as it does
                // for every payment report that ships no fee breakdown.
                $fees = self::parseNum($get('fees_total'));
                $statusRaw = $get('status');

                $out[] = [
                    'sub_order_id' => $subId,
                    'settlement_amount' => Helpers::round2($amt),
                    'settlement_date' => self::parseDate($get('settlement_date')),
                    'fees_total' => self::moneyOk($fees) ? $fees : null,
                    'status' => ($statusRaw !== null && $statusRaw !== '') ? self::normOrderStatus($statusRaw) : null,
                ];
            } elseif ($kind === 'returns') {
                $out[] = [
                    'sub_order_id' => $subId,
                    'return_type' => self::normReturnType($get('return_type')),
                    'reason' => self::text($get('reason'), self::MAX['reason']),
                    'awb' => self::text($get('awb'), self::MAX['awb']),
                    'initiated_date' => self::parseDate($get('initiated_date')),
                    'expected_date' => self::parseDate($get('expected_date')),
                    'sku' => self::text($get('sku'), self::MAX['sku']),
                    'qty' => min(self::MAX['qty'], max(1, (int) round(self::parseNum($get('qty')) ?: 1))),
                    'status' => self::normReturnStatus($get('status')),
                ];
            }
        }

        return ['rows' => $out, 'errors' => $errors];
    }

    /* ---------------- staging ---------------- */

    public static function stage($ws, $user, string $kind, string $filename, string $contents): array
    {
        [$headers, $raw, $firstDataLine] = self::parseFile($contents, $filename, $kind);

        if (!$raw) {
            throw new ApiError(400, 'The file has no data rows');
        }

        ['mapping' => $mapping, 'missing' => $missing] = self::autoMap($kind, $headers);
        if ($missing) {
            throw new ApiError(
                422,
                "Couldn't find required column(s): " . implode(', ', $missing),
                ['headers' => $headers, 'mapping' => (object) $mapping]
            );
        }

        ['rows' => $rows, 'errors' => $errors] = self::normalizeRows($kind, $raw, $mapping, $firstDataLine);

        $id = Helpers::uid('upl');
        DB::insert(
            "INSERT INTO uploads (id, workspace_id, kind, filename, status, mapping_json, staged_json, rows_total, rows_failed, errors_json, uploaded_by)
             VALUES (?, ?, ?, ?, 'parsed', ?, ?, ?, ?, ?, ?)",
            [
                $id, $ws->id, $kind, $filename,
                json_encode($mapping, JSON_UNESCAPED_UNICODE),
                json_encode($rows, JSON_UNESCAPED_UNICODE),
                count($raw), count($errors),
                json_encode($errors, JSON_UNESCAPED_UNICODE),
                $user->id,
            ]
        );

        return [
            'uploadId' => $id,
            'kind' => $kind,
            'filename' => $filename,
            'mapping' => (object) $mapping,
            'rowsTotal' => count($raw),
            'rowsValid' => count($rows),
            'rowsFailed' => count($errors),
            'sample' => array_slice($rows, 0, 8),
            'errors' => array_slice($errors, 0, 20),
        ];
    }

    /* ---------------- commit ---------------- */

    /**
     * Resolve (or auto-create) the product for an order line.
     *
     * The order the four steps run in is the whole design:
     *
     *   1. products.sku, exact — the seller's own SKU is the direct answer and
     *      nothing may override it.
     *   2. A correspondence the seller has already DECLARED, in Mapping or in
     *      Catalogs. See declaredProduct().
     *   3. Auto-create, within the plan's SKU cap.
     *   4. null at the cap — the order still imports, unlinked, and the caller
     *      raises a plan_limit alert.
     *
     * Step 2 used to be missing, and its absence quietly undid the two modules
     * that exist to state these correspondences. Accepting a mapping back-filled
     * the orders already on the books, but the next import of the same
     * marketplace SKU found no product by that name and auto-created a SECOND,
     * zero-cost product beside the one it had just been mapped to — so the
     * decision held for history and was reversed for everything after it. A
     * linked catalog variant did nothing at all: catalog_variants was read by
     * no code outside the Catalogs screen.
     */
    private static function ensureProduct($ws, array $row, array &$cache)
    {
        if (array_key_exists($row['sku'], $cache)) {
            return $cache[$row['sku']];
        }

        $p = DB::selectOne('SELECT * FROM products WHERE workspace_id = ? AND sku = ?', [$ws->id, $row['sku']]);

        if (!$p) {
            $p = self::declaredProduct($ws->id, (string) $row['sku']);
        }

        if (!$p) {
            $count = (int) DB::selectOne('SELECT COUNT(*) AS n FROM products WHERE workspace_id = ?', [$ws->id])->n;
            $plans = config('zenvory.plans');
            $limit = $ws->sku_limit ?: ($plans[$ws->plan]['skuLimit'] ?? 30);

            if ($count >= $limit) {
                $cache[$row['sku']] = null;

                return null;
            }

            $id = Helpers::uid('prd');
            DB::insert(
                'INSERT INTO products (id, workspace_id, sku, name, auto_created, stock_qty) VALUES (?, ?, ?, ?, 1, 0)',
                [$id, $ws->id, $row['sku'], $row['product_name'] ?: $row['sku']]
            );
            $p = DB::selectOne('SELECT * FROM products WHERE id = ?', [$id]);
        }

        $cache[$row['sku']] = $p;

        return $p;
    }

    /**
     * A product the seller has already said this marketplace SKU belongs to.
     *
     * Two sources, both of them explicit human decisions rather than guesses —
     * this method never scores, never fuzzy-matches and never invents a link.
     * SkuMatchService does the guessing, on the Mapping screen, where a person
     * confirms it; by the time a row reaches here the answer is already known.
     *
     * ── ORDER ───────────────────────────────────────────────────────────────
     * An accepted SKU mapping wins over a catalog variant. Both are the seller
     * speaking, but a mapping is a decision made ABOUT ORDER LINES — the row
     * only exists because this SKU turned up on orders and somebody sat down and
     * resolved it — whereas a variant link is a fact recorded about a listing.
     * When the two disagree, the one made in front of the order book is the one
     * to trust. In practice they agree; this decides the case where they do not.
     *
     * ── AMBIGUITY ───────────────────────────────────────────────────────────
     * catalog_variants is unique on (catalog_id, sku), NOT on (workspace_id,
     * sku) — the same marketplace SKU may legitimately sit in two listings, and
     * nothing stops those two variants pointing at different products. Resolving
     * that by picking a row would put a cost price on an order on the strength
     * of which catalog happened to sort first. Two distinct products means the
     * seller has not actually declared anything, so this returns null and lets
     * the line fall through to auto-create, where Mapping can pick it up.
     *
     * ── ARCHIVED PRODUCTS ───────────────────────────────────────────────────
     * Deliberately allowed, unlike SkuMatchService::suggestMany() which offers
     * only active products. That rule stops a SUGGESTION resurrecting a retired
     * SKU; this is an existing link the seller made on purpose, and an order for
     * a discontinued design is better costed against the real product than
     * against a fresh zero-cost duplicate of it.
     */
    private static function declaredProduct(string $wsId, string $sku)
    {
        if ($sku === '') {
            return null;
        }

        /* 1. An accepted mapping. Unique on (workspace_id, marketplace_sku), so
              there is at most one, and `status = 'mapped'` excludes the rows
              still waiting for a decision and the ones told to stop asking. */
        $mapped = DB::selectOne(
            "SELECT p.* FROM sku_mappings m
               JOIN products p ON p.id = m.product_id
              WHERE m.workspace_id = ? AND m.marketplace_sku = ? AND m.status = 'mapped'",
            [$wsId, $sku]
        );

        if ($mapped) {
            return $mapped;
        }

        /* 2. A linked catalog variant — one product, or nothing. */
        $linked = DB::select(
            'SELECT DISTINCT v.product_id FROM catalog_variants v
              WHERE v.workspace_id = ? AND v.sku = ? AND v.product_id IS NOT NULL',
            [$wsId, $sku]
        );

        if (count($linked) !== 1) {
            return null; // 0 = never declared, 2+ = declared two different ways
        }

        return DB::selectOne(
            'SELECT * FROM products WHERE id = ? AND workspace_id = ?',
            [$linked[0]->product_id, $wsId]
        );
    }

    public static function commit($ws, $user, string $uploadId): array
    {
        $up = DB::selectOne('SELECT * FROM uploads WHERE id = ? AND workspace_id = ?', [$uploadId, $ws->id]);
        if (!$up) {
            throw new ApiError(404, 'Upload not found');
        }
        if ($up->status === 'committed') {
            throw new ApiError(409, 'This upload was already imported');
        }

        $rows = json_decode($up->staged_json ?: '[]', true) ?: [];
        $stats = ['imported' => 0, 'updated' => 0, 'skipped' => 0, 'skuCapped' => 0];
        $cache = [];

        // One transaction for the whole file: StockService::move() and
        // AlertService::raise() run on the same connection and join it
        // automatically, so a failure part-way rolls back everything.
        DB::transaction(function () use ($ws, $user, $up, $rows, &$stats, &$cache) {
            foreach ($rows as $row) {
                if ($up->kind === 'orders') {
                    self::commitOrderRow($ws, $user, $up, $row, $stats, $cache);
                } elseif ($up->kind === 'payments') {
                    self::commitPaymentRow($ws, $up, $row, $stats);
                } elseif ($up->kind === 'returns') {
                    self::commitReturnRow($ws, $up, $row, $stats);
                }
            }

            DB::update(
                "UPDATE uploads SET status = 'committed', rows_imported = ?, rows_updated = ?, committed_at = ? WHERE id = ?",
                [$stats['imported'], $stats['updated'], Helpers::now(), $up->id]
            );
        });

        AlertService::raise($ws->id, [
            'type' => 'import_done',
            'severity' => 'info',
            'title' => ucfirst($up->kind) . ' report imported',
            'body' => "{$up->filename}: {$stats['imported']} new, {$stats['updated']} updated, {$stats['skipped']} unmatched.",
            'entityKind' => 'upload',
            'entityId' => $up->id,
            'dedupeKey' => "import:{$up->id}",
        ]);

        if ($stats['skuCapped'] > 0) {
            AlertService::raise($ws->id, [
                'type' => 'plan_limit',
                'severity' => 'critical',
                'title' => 'SKU limit reached on your plan',
                'body' => "{$stats['skuCapped']} order line(s) referenced new SKUs beyond your plan's limit. Upgrade to auto-create them.",
                'dedupeKey' => "skucap:{$up->id}",
            ]);
        }

        $recon = ReconcileService::run($ws);

        return array_merge($stats, ['reconciliation' => $recon]);
    }

    private static function commitOrderRow($ws, $user, $up, array $row, array &$stats, array &$cache): void
    {
        $existing = DB::selectOne(
            'SELECT * FROM orders WHERE workspace_id = ? AND sub_order_id = ? AND sku = ?',
            [$ws->id, $row['sub_order_id'], $row['sku']]
        );

        $product = self::ensureProduct($ws, $row, $cache);
        if (!$product) {
            $stats['skuCapped']++;
        }

        if ($existing) {
            DB::update(
                'UPDATE orders SET status = ?, order_date = COALESCE(?, order_date),
                   selling_price = COALESCE(NULLIF(?, 0), selling_price),
                   product_name = COALESCE(?, product_name), size = COALESCE(?, size),
                   state = COALESCE(?, state), qty = ?, product_id = COALESCE(product_id, ?),
                   updated_at = ? WHERE id = ?',
                [
                    $row['status'], $row['order_date'], $row['selling_price'], $row['product_name'],
                    $row['size'], $row['state'], $row['qty'], $product->id ?? null,
                    Helpers::now(), $existing->id,
                ]
            );

            // Status moved to cancelled after stock was consumed -> give it back.
            if ($existing->stock_applied && $row['status'] === 'cancelled'
                && $existing->status !== 'cancelled' && $existing->product_id) {
                StockService::move($ws->id, $existing->product_id, 'sale_reversal', (int) $existing->qty, [
                    'ref' => $existing->sub_order_id,
                    'userId' => $user->id,
                ]);
                DB::update('UPDATE orders SET stock_applied = 0 WHERE id = ?', [$existing->id]);
            }

            $stats['updated']++;

            return;
        }

        $id = Helpers::uid('ord');
        $consume = in_array($row['status'], self::STOCK_CONSUMING, true) && $product;

        DB::insert(
            "INSERT INTO orders (id, workspace_id, marketplace, sub_order_id, order_date, sku, product_id, product_name,
               qty, size, state, status, selling_price, stock_applied, upload_id)
             VALUES (?, ?, 'meesho', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $id, $ws->id, $row['sub_order_id'], $row['order_date'], $row['sku'],
                $product->id ?? null, $row['product_name'], $row['qty'], $row['size'],
                $row['state'], $row['status'], $row['selling_price'], $consume ? 1 : 0, $up->id,
            ]
        );

        if ($consume) {
            StockService::move($ws->id, $product->id, 'sale', -$row['qty'], [
                'ref' => $row['sub_order_id'],
                'userId' => $user->id,
            ]);
        }

        $stats['imported']++;
    }

    private static function commitPaymentRow($ws, $up, array $row, array &$stats): void
    {
        // PDO::MYSQL_ATTR_FOUND_ROWS is on (config/database.php), so this counts
        // rows MATCHED, not rows CHANGED — a payment report re-applied with
        // identical values still counts as merged rather than orphaned, exactly
        // as mysql2's +FOUND_ROWS flag ensured.
        $changed = DB::update(
            "UPDATE orders SET payment_status = 'settled', settlement_amount = ?, settlement_date = ?,
               fees_total = COALESCE(?, fees_total), status = COALESCE(?, status), updated_at = ?
             WHERE workspace_id = ? AND sub_order_id = ?",
            [
                $row['settlement_amount'], $row['settlement_date'], $row['fees_total'],
                $row['status'], Helpers::now(), $ws->id, $row['sub_order_id'],
            ]
        );

        if ($changed > 0) {
            $stats['updated'] += $changed;

            return;
        }

        $stats['skipped']++;
        AlertService::raise($ws->id, [
            'type' => 'orphan_settlement',
            'severity' => 'warn',
            'title' => "Settlement without an order — {$row['sub_order_id']}",
            'body' => "₹{$row['settlement_amount']} was settled for sub-order {$row['sub_order_id']}, but that order isn't in your data. Upload the matching orders report.",
            'entityKind' => 'upload',
            'entityId' => $up->id,
            'dedupeKey' => "orphan:{$row['sub_order_id']}",
        ]);
    }

    private static function commitReturnRow($ws, $up, array $row, array &$stats): void
    {
        $order = $row['sku']
            ? DB::selectOne(
                'SELECT * FROM orders WHERE workspace_id = ? AND sub_order_id = ? AND sku = ?',
                [$ws->id, $row['sub_order_id'], $row['sku']]
            )
            : DB::selectOne(
                'SELECT * FROM orders WHERE workspace_id = ? AND sub_order_id = ?',
                [$ws->id, $row['sub_order_id']]
            );

        $expected = $row['expected_date']
            ?: Helpers::addDays($row['initiated_date'] ?: Helpers::now(), (int) $ws->return_window_days);

        $existing = DB::selectOne(
            'SELECT * FROM returns WHERE workspace_id = ? AND sub_order_id = ? AND return_type = ?',
            [$ws->id, $row['sub_order_id'], $row['return_type']]
        );

        if ($existing) {
            DB::update(
                "UPDATE returns SET reason = COALESCE(?, reason), awb = COALESCE(?, awb),
                   expected_date = COALESCE(?, expected_date),
                   status = CASE WHEN status IN ('received','resolved','disputed') THEN status ELSE ? END,
                   order_id = COALESCE(order_id, ?), matched = ?, updated_at = ? WHERE id = ?",
                [
                    $row['reason'], $row['awb'], $row['expected_date'], $row['status'],
                    $order->id ?? null, $order ? 1 : 0, Helpers::now(), $existing->id,
                ]
            );
            $stats['updated']++;

            return;
        }

        DB::insert(
            'INSERT INTO returns (id, workspace_id, order_id, sub_order_id, sku, qty, return_type, reason, awb,
               initiated_date, expected_date, status, matched, upload_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                Helpers::uid('ret'), $ws->id, $order->id ?? null, $row['sub_order_id'],
                $row['sku'] ?: ($order->sku ?? null), $row['qty'], $row['return_type'],
                $row['reason'], $row['awb'], $row['initiated_date'], $expected,
                $row['status'] === 'received' ? 'received' : 'in_transit',
                $order ? 1 : 0, $up->id,
            ]
        );
        $stats['imported']++;

        if ($order) {
            DB::update(
                'UPDATE orders SET status = ?, updated_at = ? WHERE id = ?',
                [$row['return_type'] === 'rto' ? 'rto' : 'return', Helpers::now(), $order->id]
            );
        }
    }
}

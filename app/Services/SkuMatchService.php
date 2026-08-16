<?php

namespace App\Services;

use App\Support\Helpers;
use Illuminate\Support\Facades\DB;

/**
 * Fuzzy-matching marketplace SKUs to internal products, and the back-fill.
 *
 * Sellers do not type their SKUs into the marketplace the way they type them
 * into their own sheet. The same kurta ships as 'SAR_RED_M' on one channel,
 * 'sar-red-m' on the next and 'SAR RED M' in a hand-edited CSV. Every one of
 * those arrives on an order line with product_id NULL, which means no cost
 * price, which means the P&L for that line shows gross revenue and calls it
 * profit. This service is what closes that gap.
 *
 * The three steps are deliberately separate:
 *   scan()    — find the unmapped SKUs (cheap, safe to re-run)
 *   suggest() — score them against the catalogue (read-only, never writes)
 *   accept()  — the seller's decision, and the only step that touches orders
 *
 * Nothing here guesses on the seller's behalf. A 100% score still needs a human
 * to accept it, because the cost of a wrong mapping is silently wrong profit on
 * every historical line carrying that SKU.
 */
class SkuMatchService
{
    /**
     * Scores below this are not shown as suggestions.
     *
     * A tuned judgement call, not a derived constant. Measured against real SKU
     * shapes, score() lands roughly like this:
     *
     *   100     separator/case variants ('SAR_RED_M' vs 'sar-red-m')
     *   ~82-86  a channel prefix or a one-character typo on an otherwise
     *           identical SKU ('MSH_SAR_RED_M' vs 'SAR-RED-M')
     *   ~67-83  a different size or colour of the same garment
     *           ('SAR_RED_M' vs 'SAR_BLUE_M')
     *   ~11-20  genuinely different products
     *
     * So the honest boundary is the empty band between the twenties and the
     * mid-sixties, and 55 sits low in it. It is placed low on purpose: the
     * size/colour neighbours it lets through are frequently the right answer
     * and cost the seller one glance to reject, whereas a match filtered out
     * here is one they have to go and find themselves.
     *
     * The one real case that still falls outside is a SKU buried under both a
     * channel prefix AND trailing attributes ('MYNTRA-KURTA01-BLUE-XL' against
     * 'KURTA01' scores 54) — which is why every row on the page carries a
     * product picker rather than only an accept button for the suggestion.
     */
    public const THRESHOLD = 55;

    /**
     * Fold a SKU to its identity: uppercase, alphanumerics only.
     * 'SAR_RED_M', 'sar-red-m' and 'SAR RED M' all become 'SARREDM'.
     */
    public static function normalise(?string $sku): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $sku)));
    }

    /**
     * Re-read the order book for SKUs that never resolved to a product and
     * upsert one mapping row per distinct SKU.
     *
     * Safe to run as often as the seller likes: it only ever refreshes the two
     * tallies. A row the seller has already mapped or ignored keeps its status,
     * because the scan does not write `status` at all — re-running an import
     * must never quietly undo a decision somebody made on this page.
     */
    public static function scan(string $wsId): array
    {
        /* `line_count`, not `lines`: LINES is a reserved word in MySQL 8 and an
           unquoted alias by that name is a syntax error. */
        $unmapped = DB::select(
            "SELECT sku, COUNT(*) AS line_count, MAX(order_date) AS last_seen
             FROM orders
             WHERE workspace_id = ? AND product_id IS NULL AND sku <> ''
             GROUP BY sku",
            [$wsId]
        );

        $now = Helpers::now();
        $created = 0;
        $updated = 0;

        foreach ($unmapped as $row) {
            $existing = DB::selectOne(
                'SELECT id FROM sku_mappings WHERE workspace_id = ? AND marketplace_sku = ?',
                [$wsId, $row->sku]
            );

            if ($existing) {
                DB::update(
                    'UPDATE sku_mappings SET seen_count = ?, last_seen = ?, updated_at = ? WHERE id = ?',
                    [(int) $row->line_count, $row->last_seen, $now, $existing->id]
                );
                $updated++;

                continue;
            }

            DB::insert(
                "INSERT INTO sku_mappings (id, workspace_id, marketplace_sku, status, seen_count, last_seen, created_at, updated_at)
                 VALUES (?, ?, ?, 'needs_mapping', ?, ?, ?, ?)",
                [Helpers::uid('map'), $wsId, $row->sku, (int) $row->line_count, $row->last_seen, $now, $now]
            );
            $created++;
        }

        return ['found' => count($unmapped), 'created' => $created, 'updated' => $updated];
    }

    /** The best match for one SKU, or null when nothing clears THRESHOLD. */
    public static function suggest(string $wsId, string $marketplaceSku): ?array
    {
        return self::suggestMany($wsId, [$marketplaceSku])[$marketplaceSku] ?? null;
    }

    /**
     * Best matches for a batch of SKUs, keyed by the SKU as it was passed in.
     *
     * The list endpoint needs a suggestion for every row on the page. Going
     * through here reads (and normalises) the catalogue once for the whole page
     * instead of once per row — with 200 rows and 200 products that is one query
     * and 40k comparisons rather than 200 queries.
     */
    public static function suggestMany(string $wsId, array $marketplaceSkus): array
    {
        $skus = array_values(array_unique(array_filter($marketplaceSkus, static fn ($s) => (string) $s !== '')));
        if (!$skus) {
            return [];
        }

        /* Only active products are candidates: mapping history onto an archived
           SKU would resurrect a product the seller has retired. */
        $products = DB::select(
            "SELECT id, sku, name FROM products WHERE workspace_id = ? AND status = 'active'",
            [$wsId]
        );

        $candidates = [];
        foreach ($products as $p) {
            $key = self::normalise($p->sku);
            if ($key !== '') {
                $candidates[] = ['key' => $key, 'product' => $p];
            }
        }

        $out = [];
        foreach ($skus as $sku) {
            $out[$sku] = self::bestMatch($candidates, (string) $sku);
        }

        return $out;
    }

    /**
     * Map a marketplace SKU onto a product and give every historical order line
     * carrying it the cost price it has been missing.
     *
     * One transaction, because the two halves are one decision: a mapping row
     * that says 'mapped' while the orders behind it are still unlinked would be
     * a lie the P&L quietly repeats, and it would look settled enough that
     * nobody would think to run the accept again.
     *
     * Returns the number of order lines this call back-filled.
     */
    public static function accept(string $wsId, $mapping, string $productId, ?string $userId): int
    {
        return DB::transaction(static function () use ($wsId, $mapping, $productId, $userId) {
            $now = Helpers::now();

            DB::update(
                "UPDATE sku_mappings
                    SET product_id = ?, status = 'mapped', mapped_at = ?, mapped_by = ?, updated_at = ?
                  WHERE id = ? AND workspace_id = ?",
                [$productId, $now, $userId, $now, $mapping->id, $wsId]
            );

            /* The back-fill. `product_id IS NULL` is the guard that makes this
               idempotent — lines already pointing at a product (including ones
               an earlier accept filled) are left exactly as they are. */
            $filled = DB::update(
                'UPDATE orders SET product_id = ?, updated_at = ?
                  WHERE workspace_id = ? AND sku = ? AND product_id IS NULL',
                [$productId, $now, $wsId, $mapping->marketplace_sku]
            );

            /* Accumulated, not assigned: re-accepting after a fresh import fills
               only the new lines, and overwriting would erase the count of what
               the first accept repaired. */
            DB::update(
                'UPDATE sku_mappings SET orders_filled = orders_filled + ? WHERE id = ?',
                [$filled, $mapping->id]
            );

            return $filled;
        });
    }

    /** The highest-scoring candidate, or null if the best of them is still noise. */
    private static function bestMatch(array $candidates, string $marketplaceSku): ?array
    {
        $needle = self::normalise($marketplaceSku);
        if ($needle === '') {
            return null;
        }

        $best = null;

        foreach ($candidates as $c) {
            $score = self::score($needle, $c['key']);

            if ($best === null || $score > $best['score']) {
                $best = [
                    'product_id' => $c['product']->id,
                    'sku' => $c['product']->sku,
                    'name' => $c['product']->name,
                    'score' => $score,
                ];
            }

            if ($score === 100) {
                break; // nothing can beat an exact fold; stop reading the catalogue
            }
        }

        return ($best !== null && $best['score'] >= self::THRESHOLD) ? $best : null;
    }

    /**
     * Similarity of two already-normalised SKUs, 0-100.
     *
     * Both metrics are used and the better one wins, because each is blind
     * where the other sees:
     *
     *   similar_text() measures shared substrings, so it shrugs off a channel
     *     prefix or a trailing colour word ('MSHSARREDM' vs 'SARREDM') that
     *     levenshtein charges one edit per character for.
     *   levenshtein() measures edit distance, so it catches the transposed or
     *     mistyped SKU ('SARREDM' vs 'SARRDEM') that similar_text's greedy
     *     longest-common-substring recursion under-counts.
     *
     * Taking the max makes the pair as forgiving as the more suitable metric,
     * and leaves THRESHOLD as the single knob that decides what is noise.
     */
    private static function score(string $a, string $b): int
    {
        if ($a === $b) {
            return 100;
        }

        similar_text($a, $b, $percent);

        /* levenshtein() raises on arguments past 255 bytes. Both columns are
           VARCHAR(128) so this cannot fire today, but a widened column would
           otherwise turn a suggestion into a 500. */
        $lev = 0.0;
        if (strlen($a) <= 255 && strlen($b) <= 255) {
            $longest = max(strlen($a), strlen($b));
            $lev = (1 - levenshtein($a, $b) / $longest) * 100;
        }

        return (int) round(max(0.0, max((float) $percent, $lev)));
    }
}

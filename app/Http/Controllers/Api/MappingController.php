<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiError;
use App\Http\Requests\AcceptMappingRequest;
use App\Http\Resources\SkuMappingResource;
use App\Services\SkuMatchService;
use App\Support\Helpers;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * SKU mapping: the bridge between what the marketplace calls a product and what
 * the seller calls it.
 *
 * An order line whose SKU never matched a product carries no cost price, so
 * every profit figure it feeds is really just revenue. Mapping that SKU
 * back-fills the whole history behind it in one move — which is also why the
 * accept is the one endpoint here that refuses to do anything ambiguous.
 */
class MappingController extends ApiController
{
    private const STATUSES = ['needs_mapping', 'mapped', 'ignored'];

    /** Both halves of every query below share this join. */
    private const FROM = 'FROM sku_mappings m LEFT JOIN products p ON p.id = m.product_id';

    private function buildFilter(Request $request): array
    {
        $q = Helpers::listParams($request)['q'];

        $where = 'WHERE m.workspace_id = ?';
        $args = [$this->wsId($request)];

        $status = $request->query('status');
        if ($status && in_array($status, self::STATUSES, true)) {
            $where .= ' AND m.status = ?';
            $args[] = $status;
        }

        /* marketplace_sku and products.sku are utf8mb4_bin (see the schema), so
           a bare LIKE is case-sensitive and ?q=sar_red would stop matching
           SAR_RED_M — the exact SKU the seller is looking at on screen. The
           search predicate asks for the case-insensitive collation back. */
        if ($q !== '') {
            $where .= ' AND (m.marketplace_sku COLLATE utf8mb4_unicode_ci LIKE ?
                        OR p.sku COLLATE utf8mb4_unicode_ci LIKE ? OR p.name LIKE ?)';
            array_push($args, "%{$q}%", "%{$q}%", "%{$q}%");
        }

        return [$where, $args];
    }

    /** Distinct order SKUs still without a product — what the page's banner counts. */
    private function unmappedCount(string $wsId): int
    {
        return (int) DB::selectOne(
            "SELECT COUNT(DISTINCT sku) AS n FROM orders
             WHERE workspace_id = ? AND product_id IS NULL AND sku <> ''",
            [$wsId]
        )->n;
    }

    /** One mapping with its product joined, shaped for the client. */
    private function itemOut(string $id): array
    {
        $row = Num::row(
            DB::selectOne(
                'SELECT m.*, p.sku AS product_sku, p.name AS product_name ' . self::FROM . ' WHERE m.id = ?',
                [$id]
            ),
            'sku_mappings'
        );

        return (new SkuMappingResource($row))->resolve();
    }

    /* GET /mapping */
    public function index(Request $request)
    {
        /* seen_count, not created_at: the SKU sitting on forty uncosted order
           lines is the one worth mapping first. */
        ['page' => $page, 'limit' => $limit, 'offset' => $offset, 'sort' => $sort, 'dir' => $dir] =
            Helpers::listParams($request, 'seen_count');

        [$where, $args] = $this->buildFilter($request);
        $sortCol = in_array($sort, ['seen_count', 'last_seen', 'marketplace_sku', 'status'], true) ? $sort : 'seen_count';

        $total = (int) DB::selectOne('SELECT COUNT(*) AS n ' . self::FROM . " {$where}", $args)->n;

        $statusCounts = [];
        foreach (DB::select('SELECT m.status, COUNT(*) AS n ' . self::FROM . " {$where} GROUP BY m.status", $args) as $s) {
            $statusCounts[$s->status] = (int) $s->n;
        }

        $rows = Num::rows(DB::select(
            'SELECT m.*, p.sku AS product_sku, p.name AS product_name ' . self::FROM .
            " {$where} ORDER BY m.{$sortCol} {$dir} LIMIT ? OFFSET ?",
            [...$args, $limit, $offset]
        ), 'sku_mappings');

        /* Only undecided rows get scored. A mapped row already has its answer
           and an ignored one was told not to ask again, so spending the
           catalogue scan on either would be work nobody reads. */
        $pending = [];
        foreach ($rows as $r) {
            if ($r->status === 'needs_mapping') {
                $pending[] = $r->marketplace_sku;
            }
        }

        $suggestions = $pending ? SkuMatchService::suggestMany($this->wsId($request), $pending) : [];
        foreach ($rows as $r) {
            $r->suggestion = $suggestions[$r->marketplace_sku] ?? null;
        }

        return response()->json([
            'items' => SkuMappingResource::collection($rows)->resolve(),
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'statusCounts' => (object) $statusCounts,
            'unmapped' => $this->unmappedCount($this->wsId($request)),
        ]);
    }

    /* GET /mapping/export */
    public function export(Request $request)
    {
        [$where, $args] = $this->buildFilter($request);

        $rows = Num::rows(DB::select(
            'SELECT m.*, p.sku AS product_sku, p.name AS product_name ' . self::FROM .
            " {$where} ORDER BY m.seen_count DESC LIMIT 20000",
            $args
        ), 'sku_mappings');

        return Helpers::sendCSV('sku-mappings.csv', Helpers::toCSV($rows, [
            ['key' => 'marketplace_sku', 'label' => 'Marketplace SKU'],
            ['key' => 'product_sku', 'label' => 'Internal SKU'],
            ['key' => 'product_name', 'label' => 'Product'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'seen_count', 'label' => 'Order lines'],
            ['key' => 'orders_filled', 'label' => 'Orders back-filled'],
            ['key' => 'last_seen', 'label' => 'Last seen'],
            ['key' => 'mapped_at', 'label' => 'Mapped'],
        ]));
    }

    /* POST /mapping/scan — re-read the order book for unmapped SKUs */
    public function scan(Request $request)
    {
        return response()->json(SkuMatchService::scan($this->wsId($request)));
    }

    /* POST /mapping/:id/accept — link the SKU and back-fill its history */
    public function accept(AcceptMappingRequest $request, string $id)
    {
        $wsId = $this->wsId($request);

        $m = DB::selectOne('SELECT * FROM sku_mappings WHERE id = ? AND workspace_id = ?', [$id, $wsId]);
        if (!$m) {
            throw new ApiError(404, 'Mapping not found');
        }

        $product = DB::selectOne(
            'SELECT * FROM products WHERE id = ? AND workspace_id = ?',
            [(string) $request->input('product_id'), $wsId]
        );
        if (!$product) {
            throw new ApiError(404, 'Product not found');
        }

        /* Re-pointing an accepted mapping would back-fill nothing — the lines it
           would have touched already carry the first product — so the seller
           gets told instead of getting a successful-looking zero. Re-accepting
           the SAME product is allowed, and picks up lines a later import added. */
        if ($m->status === 'mapped' && $m->product_id !== $product->id) {
            $current = DB::selectOne('SELECT sku FROM products WHERE id = ?', [$m->product_id]);
            $to = $current->sku ?? 'another SKU';
            throw new ApiError(409, "{$m->marketplace_sku} is already mapped to {$to} — delete the mapping to re-point it");
        }

        $filled = SkuMatchService::accept($wsId, $m, $product->id, $this->user($request)->id);

        return response()->json([
            'item' => $this->itemOut($m->id),
            'orders_filled' => $filled,
        ]);
    }

    /* POST /mapping/:id/ignore — a SKU that is never going to match anything */
    public function ignore(Request $request, string $id)
    {
        $m = DB::selectOne('SELECT * FROM sku_mappings WHERE id = ? AND workspace_id = ?', [$id, $this->wsId($request)]);
        if (!$m) {
            throw new ApiError(404, 'Mapping not found');
        }

        /* Ignoring a mapped SKU would hide a row whose back-fill is already in
           the ledger, leaving nothing on screen to explain those linked orders. */
        if ($m->status === 'mapped') {
            throw new ApiError(409, 'This SKU is mapped — delete the mapping before ignoring it');
        }

        DB::update(
            "UPDATE sku_mappings SET status = 'ignored', updated_at = ? WHERE id = ?",
            [Helpers::now(), $m->id]
        );

        return response()->json(['item' => $this->itemOut($m->id)]);
    }

    /* DELETE /mapping/:id */
    public function destroy(Request $request, string $id)
    {
        $m = DB::selectOne('SELECT * FROM sku_mappings WHERE id = ? AND workspace_id = ?', [$id, $this->wsId($request)]);
        if (!$m) {
            throw new ApiError(404, 'Mapping not found');
        }

        /* Deliberately does not unwind the back-fill. Those order lines have
           been costed, reported on and possibly reconciled since; deleting the
           note that explains them must not silently rewrite months of P&L. The
           next scan re-creates the row as needs_mapping if the SKU is still
           arriving unlinked. */
        DB::delete('DELETE FROM sku_mappings WHERE id = ?', [$m->id]);

        return response()->json(['ok' => true]);
    }
}

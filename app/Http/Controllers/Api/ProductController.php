<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiError;
use App\Http\Requests\StoreProductRequest;
use App\Services\StockService;
use App\Support\Helpers;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The SKU master and the stock ledger. Port of routes/products.js.
 */
class ProductController extends ApiController
{
    private const SORTS = ['sku', 'name', 'category', 'cost_price', 'stock_qty', 'created_at'];

    /**
     * Every predicate is qualified with `p.`, and every query that consumes this
     * filter must therefore alias the table as `p`. MySQL drops the real table
     * name from scope once a table is aliased, so the correlated low-stock
     * subquery has to reference the alias: `WHERE id = products.workspace_id`
     * under `FROM products p` is ER_BAD_FIELD_ERROR (1054).
     */
    private function buildFilter(Request $request): array
    {
        $q = Helpers::listParams($request)['q'];

        $where = 'WHERE p.workspace_id = ?';
        $args = [$this->wsId($request)];

        $status = $request->query('status') ?: 'active';
        if ($status !== 'all') {
            $where .= ' AND p.status = ?';
            $args[] = $status;
        }

        if ($request->query('category')) {
            $where .= ' AND p.category = ?';
            $args[] = $request->query('category');
        }

        if ($request->query('stock') === 'low') {
            $where .= ' AND p.stock_qty <= COALESCE(p.reorder_point, (SELECT low_stock_default FROM workspaces WHERE id = p.workspace_id))';
        }
        if ($request->query('stock') === 'out') {
            $where .= ' AND p.stock_qty <= 0';
        }

        /* products.sku is utf8mb4_bin (see the schema) so `sku = ?` stays
           case-sensitive like SQLite's BINARY equality. SQLite's LIKE was
           case-INsensitive for ASCII, though, so the search predicate asks for
           the case-insensitive collation explicitly — otherwise ?q=kur-aqua
           would stop matching KUR-AQUA-M. */
        if ($q !== '') {
            $where .= ' AND (p.sku COLLATE utf8mb4_unicode_ci LIKE ? OR p.name LIKE ? OR p.barcode LIKE ? OR p.batch_no LIKE ?)';
            array_push($args, "%{$q}%", "%{$q}%", "%{$q}%", "%{$q}%");
        }

        return [$where, $args];
    }

    /* GET /products */
    public function index(Request $request)
    {
        ['page' => $page, 'limit' => $limit, 'offset' => $offset, 'sort' => $sort, 'dir' => $dir] =
            Helpers::listParams($request, 'created_at');

        [$where, $args] = $this->buildFilter($request);
        $sortCol = in_array($sort, self::SORTS, true) ? $sort : 'created_at';

        $total = (int) DB::selectOne("SELECT COUNT(*) AS n FROM products p {$where}", $args)->n;

        $rows = Num::rows(DB::select(
            "SELECT p.*,
               (SELECT COALESCE(SUM(qty),0) FROM orders o WHERE o.product_id = p.id AND o.status != 'cancelled' AND o.order_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)) AS sold_30d
             FROM products p {$where} ORDER BY p.{$sortCol} {$dir} LIMIT ? OFFSET ?",
            [...$args, $limit, $offset]
        ), 'products');

        $ws = $this->workspace($request);

        $categories = array_map(
            static fn ($c) => $c->category,
            DB::select(
                'SELECT DISTINCT category FROM products WHERE workspace_id = ? AND category IS NOT NULL',
                [$this->wsId($request)]
            )
        );

        $skuUsed = (int) DB::selectOne(
            'SELECT COUNT(*) AS n FROM products WHERE workspace_id = ?',
            [$this->wsId($request)]
        )->n;

        return response()->json([
            'items' => $rows,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'categories' => $categories,
            'sku_usage' => ['used' => $skuUsed, 'limit' => (int) $ws->sku_limit],
        ]);
    }

    /* GET /products/export */
    public function export(Request $request)
    {
        [$where, $args] = $this->buildFilter($request);
        $rows = DB::select("SELECT p.* FROM products p {$where} ORDER BY p.sku", $args);

        return Helpers::sendCSV('inventory.csv', Helpers::toCSV($rows, [
            ['key' => 'sku', 'label' => 'SKU'],
            ['key' => 'name', 'label' => 'Product'],
            ['key' => 'category', 'label' => 'Category'],
            ['key' => 'stock_qty', 'label' => 'Stock'],
            ['key' => 'cost_price', 'label' => 'Cost price'],
            ['key' => 'packaging_cost', 'label' => 'Packaging cost'],
            ['key' => 'gst_rate', 'label' => 'GST %'],
            ['key' => 'barcode', 'label' => 'Barcode'],
            ['key' => 'batch_no', 'label' => 'Batch'],
            ['key' => 'reorder_point', 'label' => 'Reorder point'],
            ['key' => 'status', 'label' => 'Status'],
        ]));
    }

    /* GET /products/restock-suggestions */
    public function restockSuggestions(Request $request)
    {
        return response()->json(['items' => StockService::restockSuggestions($this->workspace($request))]);
    }

    /* POST /products */
    public function store(StoreProductRequest $request)
    {
        $b = $request->all();
        $sku = trim((string) $b['sku']);
        $name = trim((string) $b['name']);

        $ws = $this->workspace($request);
        $count = (int) DB::selectOne('SELECT COUNT(*) AS n FROM products WHERE workspace_id = ?', [$ws->id])->n;

        if ($count >= (int) $ws->sku_limit) {
            $label = config('zenvory.plans')[$ws->plan]['label'] ?? $ws->plan;
            throw new ApiError(409, "Your {$label} plan allows {$ws->sku_limit} SKUs. Upgrade to add more.");
        }

        if (DB::selectOne('SELECT id FROM products WHERE workspace_id = ? AND sku = ?', [$ws->id, $sku])) {
            throw new ApiError(409, "SKU \"{$sku}\" already exists");
        }

        $id = Helpers::uid('prd');
        $trimOrNull = static fn ($v) => (is_string($v) && trim($v) !== '') ? trim($v) : null;

        DB::insert(
            'INSERT INTO products (id, workspace_id, sku, name, category, cost_price, packaging_cost, gst_rate,
               barcode, batch_no, image_url, reorder_point, stock_qty)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)',
            [
                $id, $ws->id, $sku, $name,
                $trimOrNull($b['category'] ?? null),
                (float) ($b['cost_price'] ?? 0) ?: 0,
                (float) ($b['packaging_cost'] ?? 0) ?: 0,
                (float) ($b['gst_rate'] ?? 0) ?: 5,
                $trimOrNull($b['barcode'] ?? null),
                $trimOrNull($b['batch_no'] ?? null),
                $trimOrNull($b['image_url'] ?? null),
                (array_key_exists('reorder_point', $b) && $b['reorder_point'] !== '' && $b['reorder_point'] !== null)
                    ? (int) $b['reorder_point'] : null,
            ]
        );

        $opening = (int) ($b['opening_stock'] ?? 0);
        if ($opening > 0) {
            StockService::move($ws->id, $id, 'opening', $opening, [
                'note' => 'Opening stock',
                'userId' => $this->user($request)->id,
            ]);
        }

        return response()->json([
            'item' => Num::row(DB::selectOne('SELECT * FROM products WHERE id = ?', [$id]), 'products'),
        ], 201);
    }

    /* GET /products/:id — detail + movements */
    public function show(Request $request, string $id)
    {
        $p = DB::selectOne('SELECT * FROM products WHERE id = ? AND workspace_id = ?', [$id, $this->wsId($request)]);
        if (!$p) {
            throw new ApiError(404, 'Product not found');
        }

        /* Columns are listed explicitly rather than m.*: stock_movements carries
           an internal `seq` counter that must not leak into the API response.
           seq breaks created_at ties in insertion order, which is what SQLite's
           rowid did — without it, movements written in the same second come back
           in arbitrary order. */
        $movements = Num::rows(DB::select(
            'SELECT m.id, m.workspace_id, m.product_id, m.type, m.qty, m.ref, m.note, m.created_by,
                    m.created_at, u.name AS user_name
             FROM stock_movements m LEFT JOIN users u ON u.id = m.created_by
             WHERE m.product_id = ? ORDER BY m.created_at DESC, m.seq DESC LIMIT 100',
            [$p->id]
        ), 'stock_movements');

        return response()->json([
            'item' => Num::row($p, 'products'),
            'movements' => $movements,
        ]);
    }

    /* PATCH /products/:id */
    public function update(Request $request, string $id)
    {
        $p = DB::selectOne('SELECT * FROM products WHERE id = ? AND workspace_id = ?', [$id, $this->wsId($request)]);
        if (!$p) {
            throw new ApiError(404, 'Product not found');
        }

        $b = $request->all();

        /* Two different "absent" rules, kept from the original:
             name       — `b.name?.trim() || null`, so a blank name keeps the old one
             the others — `b.x?.trim() ?? null`, so a blank string genuinely clears the field */
        $orNull = static fn ($v) => (is_string($v) && trim($v) !== '') ? trim($v) : null;
        $orEmpty = static fn (array $b, string $k) => array_key_exists($k, $b) && $b[$k] !== null
            ? trim((string) $b[$k]) : null;

        $hasReorder = array_key_exists('reorder_point', $b);
        $reorder = null;
        if ($hasReorder && $b['reorder_point'] !== '' && $b['reorder_point'] !== null) {
            $reorder = ((int) $b['reorder_point']) ?: null;
        }

        DB::update(
            'UPDATE products SET name = COALESCE(?, name), category = COALESCE(?, category),
               cost_price = COALESCE(?, cost_price), packaging_cost = COALESCE(?, packaging_cost),
               gst_rate = COALESCE(?, gst_rate), barcode = COALESCE(?, barcode), batch_no = COALESCE(?, batch_no),
               image_url = COALESCE(?, image_url),
               reorder_point = CASE WHEN ? THEN ? ELSE reorder_point END,
               status = COALESCE(?, status), auto_created = 0
             WHERE id = ?',
            [
                $orNull($b['name'] ?? null),
                $orEmpty($b, 'category'),
                array_key_exists('cost_price', $b) ? (float) $b['cost_price'] : null,
                array_key_exists('packaging_cost', $b) ? (float) $b['packaging_cost'] : null,
                array_key_exists('gst_rate', $b) ? (float) $b['gst_rate'] : null,
                $orEmpty($b, 'barcode'),
                $orEmpty($b, 'batch_no'),
                $orEmpty($b, 'image_url'),
                $hasReorder ? 1 : 0,
                $reorder,
                in_array($b['status'] ?? null, ['active', 'archived'], true) ? $b['status'] : null,
                $p->id,
            ]
        );

        return response()->json([
            'item' => Num::row(DB::selectOne('SELECT * FROM products WHERE id = ?', [$p->id]), 'products'),
        ]);
    }

    /* POST /products/:id/adjust — manual stock adjustment */
    public function adjust(Request $request, string $id)
    {
        $p = DB::selectOne('SELECT * FROM products WHERE id = ? AND workspace_id = ?', [$id, $this->wsId($request)]);
        if (!$p) {
            throw new ApiError(404, 'Product not found');
        }

        $qty = (int) $request->input('qty');
        if ($qty === 0) {
            throw new ApiError(422, 'Quantity must be a non-zero number (use negative to deduct)');
        }
        if ((int) $p->stock_qty + $qty < 0) {
            throw new ApiError(409, "Stock can't go below zero (current: {$p->stock_qty})");
        }

        $note = trim((string) $request->input('note', ''));

        StockService::move($this->wsId($request), $p->id, 'adjust', $qty, [
            'note' => $note !== '' ? $note : 'Manual adjustment',
            'userId' => $this->user($request)->id,
        ]);

        return response()->json([
            'item' => Num::row(DB::selectOne('SELECT * FROM products WHERE id = ?', [$p->id]), 'products'),
        ]);
    }

    /* DELETE /products/:id — archive (keeps history) */
    public function archive(Request $request, string $id)
    {
        $p = DB::selectOne('SELECT * FROM products WHERE id = ? AND workspace_id = ?', [$id, $this->wsId($request)]);
        if (!$p) {
            throw new ApiError(404, 'Product not found');
        }

        DB::update("UPDATE products SET status = 'archived' WHERE id = ?", [$p->id]);

        return response()->json(['ok' => true]);
    }
}

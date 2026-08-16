<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiError;
use App\Http\Requests\StoreCatalogRequest;
use App\Http\Requests\StoreVariantRequest;
use App\Http\Resources\CatalogResource;
use App\Http\Resources\CatalogVariantResource;
use App\Support\Helpers;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Marketplace listings and their variants.
 *
 * The point of the module is the last mile between a listing and the ledger: a
 * catalog whose variants are not linked to internal SKUs produces orders whose
 * cost price nobody knows. So every read carries the two counts that say how
 * far along that is (variant_count, linked_count) and a single completeness
 * score built from them.
 *
 * Permissions: `view` for the reads, `export_reports` for the CSV,
 * `manage_catalogs` for every write, wired on the routes.
 */
class CatalogController extends ApiController
{
    private const STATUSES = ['active', 'draft', 'archived'];

    /** Sort allow-list. Interpolated into SQL, so nothing else may reach it. */
    private const SORTS = ['created_at', 'name', 'status', 'price'];

    /**
     * The two counts every catalog row carries. Correlated subqueries rather
     * than a GROUP BY join: the list is paginated on catalogs, and a join to
     * catalog_variants would multiply the rows before LIMIT could be applied.
     */
    private const DERIVED = '(SELECT COUNT(*) FROM catalog_variants v WHERE v.catalog_id = c.id) AS variant_count,
             (SELECT COUNT(*) FROM catalog_variants v WHERE v.catalog_id = c.id AND v.product_id IS NOT NULL) AS linked_count';

    /** The channel slugs config/zenvory.php allows. */
    private function channels(): array
    {
        return array_column(config('zenvory.marketplaces'), 'slug');
    }

    /**
     * Listing completeness, 0-100.
     *
     * The weighting is a judgement call, so it is stated plainly here rather
     * than buried: four equal quarters, because on a marketplace listing no one
     * of these reliably outweighs the others and a finer split would invent a
     * precision this data does not have.
     *
     *   25  description non-empty — the listing says what the product is
     *   25  image_count >= 3      — three is where a marketplace gallery stops
     *                               looking half-finished
     *   25  price > 0             — the listing is actually priced
     *   25  every variant linked to an internal product, AND at least one
     *       variant exists, so an empty catalog cannot collect this quarter by
     *       having nothing to fail on
     *
     * Clamped and returned as an int: the client draws it as a ring.
     */
    private static function quality($c): int
    {
        $variants = (int) ($c->variant_count ?? 0);
        $linked = (int) ($c->linked_count ?? 0);

        $score = 0;
        $score += trim((string) ($c->description ?? '')) !== '' ? 25 : 0;
        $score += (int) ($c->image_count ?? 0) >= 3 ? 25 : 0;
        $score += (float) ($c->price ?? 0) > 0 ? 25 : 0;
        $score += ($variants > 0 && $linked === $variants) ? 25 : 0;

        return max(0, min(100, $score));
    }

    /** Attach the score to already numeric-cast rows. */
    private function withQuality(array $rows): array
    {
        foreach ($rows as $row) {
            $row->quality = self::quality($row);
        }

        return $rows;
    }

    /** One catalog with its derived counts and score, or 404. */
    private function fetchCatalog(string $wsId, string $id)
    {
        $row = DB::selectOne(
            'SELECT c.*, ' . self::DERIVED . ' FROM catalogs c WHERE c.id = ? AND c.workspace_id = ?',
            [$id, $wsId]
        );

        if (!$row) {
            throw new ApiError(404, 'Catalog not found');
        }

        $row = Num::row($row, 'catalogs');
        $row->quality = self::quality($row);

        return $row;
    }

    /** One variant with the joined internal SKU, or 404. */
    private function fetchVariant(string $wsId, string $vid)
    {
        $row = DB::selectOne(
            'SELECT v.*, p.sku AS product_sku, p.name AS product_name
             FROM catalog_variants v LEFT JOIN products p ON p.id = v.product_id
             WHERE v.id = ? AND v.workspace_id = ?',
            [$vid, $wsId]
        );

        if (!$row) {
            throw new ApiError(404, 'Variant not found');
        }

        return Num::row($row, 'catalog_variants');
    }

    /**
     * A supplied product_id has to be one of this workspace's own SKUs — the FK
     * alone would let a valid id from a neighbouring workspace through.
     * Blank/absent means "not linked".
     */
    private function resolveProductId(string $wsId, $value): ?string
    {
        $id = (is_string($value) && trim($value) !== '') ? trim($value) : null;
        if ($id === null) {
            return null;
        }

        $p = DB::selectOne('SELECT id FROM products WHERE id = ? AND workspace_id = ?', [$id, $wsId]);
        if (!$p) {
            throw new ApiError(422, 'That internal SKU is not in this workspace');
        }

        return $p->id;
    }

    private function buildFilter(Request $request): array
    {
        $q = Helpers::listParams($request)['q'];

        $where = 'WHERE c.workspace_id = ?';
        $args = [$this->wsId($request)];

        $status = $request->query('status');
        if ($status && in_array($status, self::STATUSES, true)) {
            $where .= ' AND c.status = ?';
            $args[] = $status;
        }

        $channel = $request->query('channel_code');
        if ($channel && in_array($channel, $this->channels(), true)) {
            $where .= ' AND c.channel_code = ?';
            $args[] = $channel;
        }

        /* catalog_ref is utf8mb4_bin (identity, not prose) so a bare LIKE on it
           would be case-sensitive while the name search is not. The search box
           is one box, so the collation is asked for explicitly here. */
        if ($q !== '') {
            $where .= ' AND (c.name LIKE ? OR c.catalog_ref COLLATE utf8mb4_unicode_ci LIKE ? OR c.description LIKE ?)';
            array_push($args, "%{$q}%", "%{$q}%", "%{$q}%");
        }

        return [$where, $args];
    }

    /* GET /catalogs */
    public function index(Request $request)
    {
        ['page' => $page, 'limit' => $limit, 'offset' => $offset, 'sort' => $sort, 'dir' => $dir] =
            Helpers::listParams($request, 'created_at');

        [$where, $args] = $this->buildFilter($request);
        $sortCol = in_array($sort, self::SORTS, true) ? $sort : 'created_at';

        $total = (int) DB::selectOne("SELECT COUNT(*) AS n FROM catalogs c {$where}", $args)->n;

        $statusCounts = [];
        foreach (DB::select("SELECT c.status, COUNT(*) AS n FROM catalogs c {$where} GROUP BY c.status", $args) as $s) {
            $statusCounts[$s->status] = (int) $s->n;
        }

        $rows = $this->withQuality(Num::rows(DB::select(
            'SELECT c.*, ' . self::DERIVED . " FROM catalogs c {$where} ORDER BY c.{$sortCol} {$dir} LIMIT ? OFFSET ?",
            [...$args, $limit, $offset]
        ), 'catalogs'));

        return response()->json([
            'items' => CatalogResource::collection($rows)->resolve(),
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'statusCounts' => (object) $statusCounts,
        ]);
    }

    /* GET /catalogs/export */
    public function export(Request $request)
    {
        [$where, $args] = $this->buildFilter($request);

        $rows = $this->withQuality(Num::rows(DB::select(
            'SELECT c.*, ' . self::DERIVED . " FROM catalogs c {$where} ORDER BY c.created_at DESC LIMIT 20000",
            $args
        ), 'catalogs'));

        return Helpers::sendCSV('catalogs.csv', Helpers::toCSV($rows, [
            ['key' => 'name', 'label' => 'Catalog'],
            ['key' => 'catalog_ref', 'label' => 'Catalog ref'],
            ['key' => 'channel_code', 'label' => 'Channel'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'price', 'label' => 'Price'],
            ['key' => 'image_count', 'label' => 'Images'],
            ['key' => 'variant_count', 'label' => 'Variants'],
            ['key' => 'linked_count', 'label' => 'Linked variants'],
            ['key' => 'quality', 'label' => 'Quality %'],
            ['key' => 'description', 'label' => 'Description'],
            ['key' => 'created_at', 'label' => 'Created'],
        ]));
    }

    /* POST /catalogs */
    public function store(StoreCatalogRequest $request)
    {
        $b = $request->all();
        $wsId = $this->wsId($request);
        $trimOrNull = static fn ($v) => (is_string($v) && trim($v) !== '') ? trim($v) : null;

        /* The unique key is (workspace_id, catalog_ref) and MySQL would answer a
           collision with a 1062 the client cannot read. Check first so the
           seller gets the sentence instead. A null ref is allowed to repeat —
           MySQL does not consider two NULLs equal in a unique key. */
        $ref = $trimOrNull($b['catalog_ref'] ?? null);
        if ($ref !== null && DB::selectOne(
            'SELECT id FROM catalogs WHERE workspace_id = ? AND catalog_ref = ?',
            [$wsId, $ref]
        )) {
            throw new ApiError(409, 'That catalog reference already exists');
        }

        $id = Helpers::uid('cat');

        DB::insert(
            'INSERT INTO catalogs (id, workspace_id, name, catalog_ref, channel_code, status, description,
               image_count, price, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $id, $wsId, trim((string) $b['name']), $ref,
                in_array($b['channel_code'] ?? null, $this->channels(), true) ? $b['channel_code'] : 'meesho',
                in_array($b['status'] ?? null, self::STATUSES, true) ? $b['status'] : 'active',
                $trimOrNull($b['description'] ?? null),
                max(0, (int) ($b['image_count'] ?? 0)),
                (array_key_exists('price', $b) && $b['price'] !== null && $b['price'] !== '')
                    ? Helpers::round2((float) $b['price']) : null,
                $this->user($request)->id,
            ]
        );

        return response()->json([
            'item' => (new CatalogResource($this->fetchCatalog($wsId, $id)))->resolve(),
        ], 201);
    }

    /* GET /catalogs/:id — the catalog and its variants */
    public function show(Request $request, string $id)
    {
        $wsId = $this->wsId($request);
        $catalog = $this->fetchCatalog($wsId, $id);

        $variants = Num::rows(DB::select(
            'SELECT v.*, p.sku AS product_sku, p.name AS product_name
             FROM catalog_variants v LEFT JOIN products p ON p.id = v.product_id
             WHERE v.catalog_id = ? AND v.workspace_id = ? ORDER BY v.sku',
            [$catalog->id, $wsId]
        ), 'catalog_variants');

        return response()->json([
            'catalog' => (new CatalogResource($catalog))->resolve(),
            'variants' => CatalogVariantResource::collection($variants)->resolve(),
        ]);
    }

    /* PATCH /catalogs/:id */
    public function update(Request $request, string $id)
    {
        $wsId = $this->wsId($request);

        $c = DB::selectOne('SELECT * FROM catalogs WHERE id = ? AND workspace_id = ?', [$id, $wsId]);
        if (!$c) {
            throw new ApiError(404, 'Catalog not found');
        }

        $b = $request->all();
        $trimOrNull = static fn ($v) => (is_string($v) && trim($v) !== '') ? trim($v) : null;

        /* catalog_ref and description are nullable columns the seller can also
           CLEAR, which COALESCE cannot express — a sent-but-blank value has to
           reach the row as NULL. `CASE WHEN <key was sent> THEN ? ELSE col END`
           is the same shape products.reorder_point uses. */
        $hasRef = array_key_exists('catalog_ref', $b);
        $ref = $hasRef ? $trimOrNull($b['catalog_ref']) : null;

        if ($ref !== null && DB::selectOne(
            'SELECT id FROM catalogs WHERE workspace_id = ? AND catalog_ref = ? AND id != ?',
            [$wsId, $ref, $c->id]
        )) {
            throw new ApiError(409, 'That catalog reference already exists');
        }

        $hasDescription = array_key_exists('description', $b);

        DB::update(
            'UPDATE catalogs SET name = COALESCE(?, name),
               catalog_ref = CASE WHEN ? THEN ? ELSE catalog_ref END,
               channel_code = COALESCE(?, channel_code), status = COALESCE(?, status),
               description = CASE WHEN ? THEN ? ELSE description END,
               image_count = COALESCE(?, image_count), price = COALESCE(?, price),
               updated_at = ? WHERE id = ?',
            [
                $trimOrNull($b['name'] ?? null),
                $hasRef ? 1 : 0, $ref,
                in_array($b['channel_code'] ?? null, $this->channels(), true) ? $b['channel_code'] : null,
                in_array($b['status'] ?? null, self::STATUSES, true) ? $b['status'] : null,
                $hasDescription ? 1 : 0, $hasDescription ? $trimOrNull($b['description']) : null,
                array_key_exists('image_count', $b) ? max(0, (int) $b['image_count']) : null,
                (array_key_exists('price', $b) && $b['price'] !== null && $b['price'] !== '')
                    ? Helpers::round2((float) $b['price']) : null,
                Helpers::now(),
                $c->id,
            ]
        );

        return response()->json([
            'item' => (new CatalogResource($this->fetchCatalog($wsId, $c->id)))->resolve(),
        ]);
    }

    /* DELETE /catalogs/:id */
    public function destroy(Request $request, string $id)
    {
        $c = DB::selectOne('SELECT id FROM catalogs WHERE id = ? AND workspace_id = ?', [$id, $this->wsId($request)]);
        if (!$c) {
            throw new ApiError(404, 'Catalog not found');
        }

        // catalog_variants.catalog_id is ON DELETE CASCADE, so the variants go
        // with it in the same statement — nothing to clean up by hand.
        DB::delete('DELETE FROM catalogs WHERE id = ?', [$c->id]);

        return response()->json(['ok' => true]);
    }

    /* POST /catalogs/:id/variants */
    public function storeVariant(StoreVariantRequest $request, string $id)
    {
        $wsId = $this->wsId($request);

        $catalog = DB::selectOne('SELECT id FROM catalogs WHERE id = ? AND workspace_id = ?', [$id, $wsId]);
        if (!$catalog) {
            throw new ApiError(404, 'Catalog not found');
        }

        $b = $request->all();
        $trimOrNull = static fn ($v) => (is_string($v) && trim($v) !== '') ? trim($v) : null;
        $sku = trim((string) $b['sku']);

        // (catalog_id, sku) is unique and the column is utf8mb4_bin, so this
        // lookup compares exactly the way the index does.
        if (DB::selectOne('SELECT id FROM catalog_variants WHERE catalog_id = ? AND sku = ?', [$catalog->id, $sku])) {
            throw new ApiError(409, "SKU \"{$sku}\" is already on this catalog");
        }

        $vid = Helpers::uid('cvr');

        DB::insert(
            'INSERT INTO catalog_variants (id, workspace_id, catalog_id, sku, product_id, size, colour, price)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $vid, $wsId, $catalog->id, $sku,
                $this->resolveProductId($wsId, $b['product_id'] ?? null),
                $trimOrNull($b['size'] ?? null),
                $trimOrNull($b['colour'] ?? null),
                (array_key_exists('price', $b) && $b['price'] !== null && $b['price'] !== '')
                    ? Helpers::round2((float) $b['price']) : null,
            ]
        );

        return response()->json([
            'item' => (new CatalogVariantResource($this->fetchVariant($wsId, $vid)))->resolve(),
        ], 201);
    }

    /* PATCH /catalogs/:id/variants/:vid — edit, or link/unlink the internal SKU */
    public function updateVariant(Request $request, string $id, string $vid)
    {
        $wsId = $this->wsId($request);

        $v = DB::selectOne(
            'SELECT * FROM catalog_variants WHERE id = ? AND catalog_id = ? AND workspace_id = ?',
            [$vid, $id, $wsId]
        );
        if (!$v) {
            throw new ApiError(404, 'Variant not found');
        }

        $b = $request->all();
        // Named $x, not $v: $v is the variant row this whole method reads from.
        $trimOrNull = static fn ($x) => (is_string($x) && trim($x) !== '') ? trim($x) : null;

        $sku = $trimOrNull($b['sku'] ?? null);
        if ($sku !== null && $sku !== $v->sku && DB::selectOne(
            'SELECT id FROM catalog_variants WHERE catalog_id = ? AND sku = ? AND id != ?',
            [$v->catalog_id, $sku, $v->id]
        )) {
            throw new ApiError(409, "SKU \"{$sku}\" is already on this catalog");
        }

        /* Sending product_id: '' is how the drawer unlinks a variant, so the
           key's presence — not its truthiness — decides whether the column is
           written. Same for size and colour, which are genuinely clearable. */
        $hasProduct = array_key_exists('product_id', $b);
        $hasSize = array_key_exists('size', $b);
        $hasColour = array_key_exists('colour', $b);

        DB::update(
            'UPDATE catalog_variants SET sku = COALESCE(?, sku),
               product_id = CASE WHEN ? THEN ? ELSE product_id END,
               size = CASE WHEN ? THEN ? ELSE size END,
               colour = CASE WHEN ? THEN ? ELSE colour END,
               price = COALESCE(?, price), updated_at = ? WHERE id = ?',
            [
                $sku,
                $hasProduct ? 1 : 0, $hasProduct ? $this->resolveProductId($wsId, $b['product_id']) : null,
                $hasSize ? 1 : 0, $hasSize ? $trimOrNull($b['size']) : null,
                $hasColour ? 1 : 0, $hasColour ? $trimOrNull($b['colour']) : null,
                (array_key_exists('price', $b) && $b['price'] !== null && $b['price'] !== '')
                    ? Helpers::round2((float) $b['price']) : null,
                Helpers::now(),
                $v->id,
            ]
        );

        return response()->json([
            'item' => (new CatalogVariantResource($this->fetchVariant($wsId, $v->id)))->resolve(),
        ]);
    }

    /* DELETE /catalogs/:id/variants/:vid */
    public function destroyVariant(Request $request, string $id, string $vid)
    {
        $wsId = $this->wsId($request);

        $v = DB::selectOne(
            'SELECT id FROM catalog_variants WHERE id = ? AND catalog_id = ? AND workspace_id = ?',
            [$vid, $id, $wsId]
        );
        if (!$v) {
            throw new ApiError(404, 'Variant not found');
        }

        DB::delete('DELETE FROM catalog_variants WHERE id = ?', [$v->id]);

        return response()->json(['ok' => true]);
    }
}

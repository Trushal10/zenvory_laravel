<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One catalog, as the listings grid and the detail drawer read it.
 *
 * The resource is handed a plain stdClass from a raw query (already numeric-cast
 * by Num::row), not an Eloquent model, so the row is read as an array with `??`
 * defaults rather than through property access: a SELECT that omits a column —
 * the counts are only present on the queries that derive them — must not raise
 * an undefined-property warning on the way out.
 */
class CatalogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $c = (array) $this->resource;

        return [
            'id' => $c['id'],
            'workspace_id' => $c['workspace_id'] ?? null,
            'name' => $c['name'],
            'catalog_ref' => $c['catalog_ref'] ?? null,
            'channel_code' => $c['channel_code'] ?? null,
            'status' => $c['status'] ?? null,
            'description' => $c['description'] ?? null,
            'image_count' => (int) ($c['image_count'] ?? 0),
            // Nullable on purpose: a listing with no price yet is not a ₹0 listing.
            'price' => $c['price'] ?? null,

            /* Derived per request rather than stored, so a variant linked from
               the drawer moves the score with no write to the catalog row. */
            'variant_count' => (int) ($c['variant_count'] ?? 0),
            'linked_count' => (int) ($c['linked_count'] ?? 0),
            'quality' => (int) ($c['quality'] ?? 0),

            'created_by' => $c['created_by'] ?? null,
            'created_at' => $c['created_at'] ?? null,
            'updated_at' => $c['updated_at'] ?? null,
        ];
    }
}

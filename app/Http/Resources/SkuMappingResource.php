<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the mapping list.
 *
 * The controller hands this raw query rows that have already been through
 * Num::rows(), so the numerics are typed by the time they get here — this class
 * is about SHAPE only: which columns the client is allowed to see, and the two
 * derived keys the raw row does not carry.
 *
 * `suggestion` is that second kind of key. The controller attaches it (or
 * leaves it null) per row; null is meaningful and is sent, because the page
 * renders "No close match" for it rather than an empty cell.
 */
class SkuMappingResource extends JsonResource
{
    public function toArray($request): array
    {
        $m = $this->resource;

        return [
            'id' => $m->id,
            'marketplace_sku' => $m->marketplace_sku,
            'status' => $m->status,

            // The internal product, joined in by the list/detail queries.
            'product_id' => $m->product_id,
            'product_sku' => $m->product_sku ?? null,
            'product_name' => $m->product_name ?? null,

            'seen_count' => $m->seen_count,
            'orders_filled' => $m->orders_filled,
            'last_seen' => $m->last_seen,
            'mapped_at' => $m->mapped_at,
            'mapped_by' => $m->mapped_by,

            // { product_id, sku, name, score } or null below the match threshold.
            'suggestion' => $m->suggestion ?? null,

            'created_at' => $m->created_at,
            'updated_at' => $m->updated_at,
        ];
    }
}

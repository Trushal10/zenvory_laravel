<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One catalog variant.
 *
 * `sku` is the marketplace's SKU for the variant; `product_sku` / `product_name`
 * come from the LEFT JOIN on products and are null while the variant is
 * unlinked. Keeping both on the same object is what lets the drawer show "the
 * listing calls this SAR-RED-M, we call it SAR-014" without a second lookup.
 */
class CatalogVariantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $v = (array) $this->resource;

        return [
            'id' => $v['id'],
            'workspace_id' => $v['workspace_id'] ?? null,
            'catalog_id' => $v['catalog_id'] ?? null,
            'sku' => $v['sku'],
            'product_id' => $v['product_id'] ?? null,
            'size' => $v['size'] ?? null,
            'colour' => $v['colour'] ?? null,
            'price' => $v['price'] ?? null,

            // joined from products — null until the variant is mapped
            'product_sku' => $v['product_sku'] ?? null,
            'product_name' => $v['product_name'] ?? null,

            'created_at' => $v['created_at'] ?? null,
            'updated_at' => $v['updated_at'] ?? null,
        ];
    }
}

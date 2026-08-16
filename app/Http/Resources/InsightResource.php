<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the per-SKU insight ranking.
 *
 * InsightService::perSku() carries more than the panels need — units and the
 * SKU's share of gross, both of which the CSV export prints. This shapes the
 * six fields the "Earning the most" / "Leaking money" panels actually render,
 * so the JSON the page downloads stays the size of what it draws.
 *
 * The resource is fed plain aggregate arrays, not model rows, hence reading
 * through $this->resource rather than the magic property accessor.
 */
class InsightResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $row = $this->resource;

        return [
            'sku' => $row['sku'],
            // Null on a line the importer could not match to a product and that
            // carried no marketplace title; the client falls back to the SKU.
            'product_name' => $row['product_name'],
            'orders' => $row['orders'],
            'gross' => $row['gross'],
            'profit' => $row['profit'],
            'margin' => $row['margin'],
        ];
    }
}

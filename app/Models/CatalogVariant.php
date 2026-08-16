<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatalogVariant extends ZenvoryModel
{
    protected $table = 'catalog_variants';

    protected $casts = [
        'price' => 'float',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'workspace_id');
    }

    public function catalog(): BelongsTo
    {
        return $this->belongsTo(Catalog::class, 'catalog_id');
    }

    /**
     * The link to an internal SKU. Null until the seller maps it, and set back
     * to null by the FK if the product row is ever removed — which is why the
     * completeness score reads product_id rather than trusting a cached flag.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}

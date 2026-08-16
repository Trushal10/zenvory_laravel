<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One mangled marketplace SKU and the internal product it resolves to.
 *
 * `product_id` stays null until somebody accepts the mapping, which is why the
 * relation below is the only nullable one on this model: an unmapped row is the
 * normal state, not a broken one.
 */
class SkuMapping extends ZenvoryModel
{
    protected $table = 'sku_mappings';

    protected $casts = [
        'seen_count' => 'integer',
        'orders_filled' => 'integer',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'workspace_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** Who accepted the mapping. mapped_by is a users.id, deliberately not an FK. */
    public function mapper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mapped_by');
    }
}

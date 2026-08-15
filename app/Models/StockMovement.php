<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the stock ledger. Stock is never edited directly — every change
 * to products.stock_qty is paired with a row here.
 *
 * The table also carries an internal `seq` AUTO_INCREMENT column that breaks
 * created_at ties in insertion order (created_at is only second-resolution and
 * the ledger regularly writes several movements inside one second). It is
 * deliberately never selected into an API response; see StockService and the
 * product detail query.
 */
class StockMovement extends ZenvoryModel
{
    protected $table = 'stock_movements';

    protected $casts = [
        'qty' => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}

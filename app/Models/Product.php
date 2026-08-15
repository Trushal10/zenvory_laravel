<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends ZenvoryModel
{
    protected $table = 'products';

    protected $casts = [
        'cost_price' => 'float',
        'packaging_cost' => 'float',
        'gst_rate' => 'float',
        'stock_qty' => 'integer',
        'reorder_point' => 'integer',
        'auto_created' => 'integer',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'workspace_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'product_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'product_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends ZenvoryModel
{
    protected $table = 'orders';

    protected $casts = [
        'qty' => 'integer',
        'selling_price' => 'float',
        'settlement_amount' => 'float',
        'fees_total' => 'float',
        'stock_applied' => 'integer',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'workspace_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(ReturnRecord::class, 'order_id');
    }

    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class, 'order_id');
    }
}

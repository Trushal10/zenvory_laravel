<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Jobwork extends ZenvoryModel
{
    protected $table = 'jobworks';

    protected $casts = [
        'qty_sent' => 'integer',
        'qty_received' => 'integer',
        'rate' => 'float',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Claim extends ZenvoryModel
{
    protected $table = 'claims';

    protected $casts = [
        'amount' => 'float',
        'recovered' => 'float',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function return(): BelongsTo
    {
        return $this->belongsTo(ReturnRecord::class, 'return_id');
    }
}

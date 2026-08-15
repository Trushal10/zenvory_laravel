<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer return or RTO.
 *
 * Named ReturnRecord because `Return` is a reserved word in PHP and cannot be a
 * class name; $table pins it back to the existing `returns` table so nothing in
 * the database or the API changes.
 */
class ReturnRecord extends ZenvoryModel
{
    protected $table = 'returns';

    protected $casts = [
        'qty' => 'integer',
        'condition_ok' => 'integer',
        'restocked' => 'integer',
        'matched' => 'integer',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class, 'claim_id');
    }
}

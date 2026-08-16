<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A bank credit the seller logged, and what the reconciler made of it.
 *
 * The reconciliation columns (matched_amount, variance, matched_count,
 * reconciled_at) stay NULL/0 until PayoutReconcileService runs, so `variance`
 * being null and `variance` being 0.00 mean different things: "never checked"
 * versus "checked, and the bank paid exactly what the settlements said".
 */
class BankPayout extends ZenvoryModel
{
    protected $table = 'bank_payouts';

    protected $casts = [
        'amount' => 'float',
        'matched_amount' => 'float',
        'variance' => 'float',
        'matched_count' => 'integer',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'workspace_id');
    }

    /**
     * created_by holds a users.id but is deliberately not a foreign key (see the
     * schema note), so a payout outlives the member who logged it and this
     * relation can legitimately resolve to null.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

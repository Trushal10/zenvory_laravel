<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One bank_payouts row, shaped for the Payments page.
 *
 * The numeric columns are already typed by the time they arrive here — the
 * controller runs every row through Num::rows($rows, 'bank_payouts'), because
 * mysqlnd hands DECIMAL back as a string. So this class casts nothing; it only
 * decides which columns leave the server and under what name.
 *
 * matched_amount / variance / reconciled_at stay null until the payout has been
 * reconciled, and the client tells "not checked yet" from "checked and square"
 * by that null — so they are passed through untouched rather than defaulted.
 */
class PayoutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $p = $this->resource;

        return [
            'id' => $p->id,
            'marketplace' => $p->marketplace,
            'amount' => $p->amount,
            'credited_on' => $p->credited_on,
            'reference' => $p->reference,
            'status' => $p->status,
            'matched_amount' => $p->matched_amount,
            'variance' => $p->variance,
            'matched_count' => $p->matched_count,
            'reconciled_at' => $p->reconciled_at,
            'notes' => $p->notes,
            // present only on the list query, which LEFT JOINs users
            'created_by_name' => $p->created_by_name ?? null,
            'created_at' => $p->created_at,
            'updated_at' => $p->updated_at,
        ];
    }
}

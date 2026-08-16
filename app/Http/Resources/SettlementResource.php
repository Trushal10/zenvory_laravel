<?php

namespace App\Http\Resources;

use App\Support\Helpers;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One order line seen as a settlement — the money view of an order.
 *
 * `gross` is selling_price, not selling_price × qty: the settlement report
 * prices a line, and PnlService::orderEconomics() reads gross the same way. The
 * two must not drift, or the Payments page and P&L would disagree on the same
 * order.
 *
 * `fees` follows that same rule — fees_total when the payment report shipped a
 * breakdown, otherwise what the credit implies (gross − settlement, floored at
 * zero). An unsettled line has no fee yet, so it answers null rather than an
 * estimate; estimating here would put a number the bank never charged next to
 * numbers that came off a statement.
 */
class SettlementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $o = $this->resource;

        $gross = Helpers::round2($o->selling_price ?? 0);
        $settled = $o->payment_status === 'settled' && $o->settlement_amount !== null;
        $settlement = $settled ? Helpers::round2($o->settlement_amount) : null;

        return [
            'id' => $o->id,
            'sub_order_id' => $o->sub_order_id,
            'marketplace' => $o->marketplace,
            'order_date' => $o->order_date,
            'sku' => $o->sku,
            'product_name' => $o->product_name,
            'qty' => $o->qty,
            'status' => $o->status,
            'payment_status' => $o->payment_status,
            'gross' => $gross,
            'settlement_amount' => $settlement,
            'settlement_date' => $o->settlement_date,
            // `??` not `?:` — a genuine zero fee stands.
            'fees' => $settled ? Helpers::round2($o->fees_total ?? max(0, $gross - $settlement)) : null,
        ];
    }
}

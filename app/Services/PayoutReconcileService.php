<?php

namespace App\Services;

use App\Support\Helpers;
use App\Support\Num;
use Illuminate\Support\Facades\DB;

/**
 * Matching a bank credit against the settlements it was supposed to pay for.
 *
 * The marketplace never tells the seller which order lines a given NEFT covers.
 * All either side has is a date and a number, so the match is done on the date
 * and judged on the number — and the two thresholds that make that work are
 * judgement calls, written down here rather than buried in the query:
 *
 *   WINDOW_DAYS = 3
 *       A settlement dated on the credit date ±3 days counts as part of that
 *       credit. Marketplaces stamp the settlement date when they *close* a
 *       payment cycle, and the money lands one to three working days later —
 *       and it lands late, not early, so the window has to reach backwards too
 *       for the report that was already dated when the batch was cut. Three days
 *       spans a weekend without swallowing the next weekly cycle; widen it and
 *       two adjacent payouts start competing for the same settlements.
 *
 *   TOLERANCE = 1.00 (one rupee)
 *       Settlements carry paise, bank credits are usually whole rupees, and a
 *       cycle of a few hundred lines rounds off by a few paise either way. Under
 *       a rupee is rounding, not a shortfall — calling it "short" would bury the
 *       genuine shortfalls in noise, which is the one number this page exists to
 *       surface.
 *
 * A settlement belongs to exactly one payout, so two credits whose windows
 * overlap cannot both claim the same money. The owner is the *nearest*
 * reconciled payout — fewest days between credited_on and the settlement date,
 * an exact tie going to the credit that was logged first — and the NOT EXISTS
 * below is that rule: skip a line only when some other reconciled payout has a
 * better claim on it than this one does.
 *
 * Nearest, and not "whoever reconciled first", because the verdict has to be a
 * function of the data rather than of the order the seller happened to press the
 * button in. First-claim-wins is not symmetric: once two overlapping payouts
 * were both reconciled, each one sat inside the other's window, so re-checking
 * either wiped its match to zero and reported a matched credit as short. The
 * seller could destroy a correct reconciliation just by pressing Re-check.
 * Distance is symmetric, so re-running any payout — in any order, any number of
 * times — reproduces the same partition.
 *
 * The tie-break is created_at (then id, which is unique, so the order is total):
 * on an exact tie the credit already on the books keeps its settlements, and a
 * second credit logged for the same day is left holding the shortfall — which is
 * the honest reading, since nothing new settled to back it. Breaking the tie on
 * id alone would let a newly logged duplicate flip an established, matched
 * payout to "0 matched" on the strength of a random string.
 *
 * A payout logged later can still take settlements off an earlier one when it is
 * genuinely nearer to them; that leaves the earlier payout's *stored* verdict
 * stale until it is re-checked, which is exactly what the Re-check button is for
 * and is now safe to press.
 */
class PayoutReconcileService
{
    /** Days either side of credited_on a settlement may sit and still count. */
    public const WINDOW_DAYS = 3;

    /** Rupee rounding tolerance — |variance| at or under this is a match. */
    public const TOLERANCE = 1.00;

    /**
     * Match one payout, write the verdict, and hand back the updated row.
     *
     * $payout is a raw bank_payouts row already scoped to its workspace by the
     * caller (the controller fetches it with `AND workspace_id = ?`).
     */
    public static function run($payout)
    {
        $from = Helpers::addDays($payout->credited_on, -self::WINDOW_DAYS);
        $to = Helpers::addDays($payout->credited_on, self::WINDOW_DAYS);

        /* An int class constant, so interpolating it into the INTERVAL — which
           cannot take a bound parameter — carries no user input. */
        $window = self::WINDOW_DAYS;

        /* `status <> 'cancelled'` for the same reason the settlements list carries
           it: a cancelled line never settles, and counting one here would put
           money into matched_amount that the seller cannot find on the tab that
           is supposed to explain the number. */
        $agg = DB::selectOne(
            "SELECT COALESCE(SUM(o.settlement_amount), 0) AS matched_amount, COUNT(*) AS matched_count
             FROM orders o
             WHERE o.workspace_id = ?
               AND o.status <> 'cancelled'
               AND o.payment_status = 'settled'
               AND o.settlement_date IS NOT NULL
               AND o.settlement_date BETWEEN ? AND ?
               AND NOT EXISTS (
                 SELECT 1 FROM bank_payouts b
                 WHERE b.workspace_id = o.workspace_id
                   AND b.id <> ?
                   AND b.reconciled_at IS NOT NULL
                   AND o.settlement_date BETWEEN DATE_SUB(b.credited_on, INTERVAL {$window} DAY)
                                             AND DATE_ADD(b.credited_on, INTERVAL {$window} DAY)
                   AND (
                     ABS(DATEDIFF(o.settlement_date, b.credited_on)) < ABS(DATEDIFF(o.settlement_date, ?))
                     OR (ABS(DATEDIFF(o.settlement_date, b.credited_on)) = ABS(DATEDIFF(o.settlement_date, ?))
                         AND (b.created_at < ? OR (b.created_at = ? AND b.id < ?)))
                   )
               )",
            [
                $payout->workspace_id, $from, $to, $payout->id,
                $payout->credited_on, $payout->credited_on,
                $payout->created_at, $payout->created_at, $payout->id,
            ]
        );

        $matchedAmount = Helpers::round2($agg->matched_amount);
        $matchedCount = (int) $agg->matched_count;

        /* Signed on purpose: negative is the bank paying LESS than the
           settlements say it owed, which is the case worth chasing. */
        $variance = Helpers::round2(((float) $payout->amount) - $matchedAmount);

        $status = abs($variance) <= self::TOLERANCE
            ? 'matched'
            : ($variance < 0 ? 'short' : 'over');

        DB::update(
            'UPDATE bank_payouts SET matched_amount = ?, matched_count = ?, variance = ?, status = ?,
               reconciled_at = ?, updated_at = ? WHERE id = ?',
            [$matchedAmount, $matchedCount, $variance, $status, Helpers::now(), Helpers::now(), $payout->id]
        );

        return Num::row(
            DB::selectOne('SELECT * FROM bank_payouts WHERE id = ?', [$payout->id]),
            'bank_payouts'
        );
    }
}

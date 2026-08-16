<?php

namespace Database\Seeders;

use App\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo data for the modules added after the initial port: tasks, bank payouts,
 * catalogs (+ variants) and the mangled SKUs the mapping screen exists to fix.
 *
 * Split out of ZenvorySeeder rather than folded into it so the original stays a
 * faithful port of the Express seed. Like that seeder this one is a no-op on a
 * workspace it has already touched, so `php artisan db:seed` is safe to re-run.
 *
 * Seller insights and the AI manager get no seed data of their own — both read
 * the orders, returns and products the base seeder already wrote.
 */
class ModuleSeeder extends Seeder
{
    public function run(): void
    {
        $ws = DB::selectOne(
            'SELECT w.* FROM workspaces w
             JOIN users u ON u.workspace_id = w.id AND u.email = ?
             LIMIT 1',
            ['demo@zenvory.app']
        );

        if (!$ws) {
            $this->command?->warn('ModuleSeeder: demo workspace not found — run ZenvorySeeder first.');

            return;
        }

        $team = DB::select(
            'SELECT id, email, role FROM users WHERE workspace_id = ? ORDER BY created_at',
            [$ws->id]
        );
        $byEmail = [];
        foreach ($team as $u) {
            $byEmail[$u->email] = $u->id;
        }
        $owner = $byEmail['demo@zenvory.app'] ?? ($team[0]->id ?? null);

        $this->seedTasks($ws->id, $owner, $byEmail);
        $this->seedPayouts($ws->id, $owner);
        $this->seedCatalogs($ws->id, $owner);
        $this->seedUnmappedOrders($ws->id);

        $this->command?->info('ModuleSeeder: tasks, payouts, catalogs and unmapped SKUs ready.');
    }

    /* ---------------- tasks ---------------- */

    private function seedTasks(string $wsId, ?string $owner, array $byEmail): void
    {
        if ($this->has('tasks', $wsId)) {
            return;
        }

        $rows = [
            ['Reconcile last week payout', 'UTR short by ~4%. Check the settlement window.', $owner, 'high', 'doing', Helpers::addDays(null, 1)],
            ['Map stray SKUs from the last import', 'Five marketplace SKUs still have no cost price behind them.', $byEmail['ravi@zenvory.app'] ?? $owner, 'normal', 'todo', Helpers::addDays(null, 3)],
            ['Photoshoot for the new chiffon catalog', 'Need at least 3 images before it goes live.', $byEmail['asha@zenvory.app'] ?? $owner, 'low', 'todo', Helpers::addDays(null, 9)],
            ['Chase courier on the stuck RTO batch', 'Four returns past their expected date.', $byEmail['kiran@zenvory.app'] ?? $owner, 'high', 'todo', Helpers::addDays(null, 2)],
            ['Set up GST filing folder', 'For Q2.', $owner, 'low', 'done', Helpers::daysAgo(6)],
            ['Negotiate stitching rate with Rafiq', 'Current rate is eating the kurti margin.', $byEmail['asha@zenvory.app'] ?? $owner, 'normal', 'cancelled', null],
        ];

        foreach ($rows as [$title, $notes, $assignee, $priority, $status, $due]) {
            DB::insert(
                'INSERT INTO tasks (id, workspace_id, title, notes, assignee_id, created_by, priority, status, due_date, completed_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    Helpers::uid('tsk'), $wsId, $title, $notes, $assignee, $owner,
                    $priority, $status, $due,
                    $status === 'done' ? Helpers::now() : null,
                ]
            );
        }
    }

    /* ---------------- bank payouts ---------------- */

    /**
     * Three credits left deliberately unreconciled, so the Reconcile button on
     * the Payments screen has something to do. The amounts are derived from the
     * settlements actually dated in each window, so a match is a real match —
     * and the middle one is short by 6%, which is the case the module exists for.
     */
    private function seedPayouts(string $wsId, ?string $owner): void
    {
        if ($this->has('bank_payouts', $wsId)) {
            return;
        }

        foreach ([[7, 1.0], [17, 0.94], [27, 1.0]] as $i => [$daysAgo, $factor]) {
            $on = Helpers::daysAgo($daysAgo);

            $sum = (float) (DB::selectOne(
                "SELECT COALESCE(SUM(settlement_amount), 0) AS s
                   FROM orders
                  WHERE workspace_id = ? AND payment_status = 'settled'
                    AND settlement_date BETWEEN ? AND ?",
                [$wsId, Helpers::addDays($on, -3), Helpers::addDays($on, 3)]
            )->s ?? 0);

            // Nothing settled in that window on a thin dataset — fall back to a
            // plausible figure rather than logging a zero-rupee credit.
            $amount = $sum > 0 ? $sum * $factor : 4800 * $factor;

            DB::insert(
                'INSERT INTO bank_payouts (id, workspace_id, marketplace, amount, credited_on, reference, status, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    Helpers::uid('pyt'), $wsId, 'meesho', Helpers::round2($amount), $on,
                    'UTR' . str_pad((string) (830041 + $i * 137), 9, '0', STR_PAD_LEFT),
                    'unreconciled',
                    $factor < 1 ? 'Looks light against the settlements around it.' : null,
                    $owner,
                ]
            );
        }
    }

    /* ---------------- catalogs ---------------- */

    private function seedCatalogs(string $wsId, ?string $owner): void
    {
        if ($this->has('catalogs', $wsId)) {
            return;
        }

        $products = DB::select(
            "SELECT id, sku FROM products WHERE workspace_id = ? AND status = 'active' ORDER BY sku LIMIT 12",
            [$wsId]
        );
        $pick = static fn (int $i) => $products[$i] ?? null;

        /* Deliberately uneven: the first is complete and scores full marks, the
           second has no description or images, the third has variants nothing is
           linked to — one catalog per band of the quality ring. */
        $catalogs = [
            ['Festive Silk-Blend Saree Set', 'CAT-88214', 'meesho', 'active', 'Six-colour festive range, blouse piece included. Ships in a poly bag with a tissue wrap.', 6, 1299.00, [0, 1, 2]],
            ['Daily Cotton Kurti Pack', 'CAT-88215', 'meesho', 'active', null, 0, 649.00, [3, 4]],
            ['Kids Party Frock — Winter', 'CAT-88219', 'flipkart', 'draft', 'Ages 2-8. Lining stitched in.', 4, 899.00, []],
        ];

        foreach ($catalogs as [$name, $ref, $channel, $status, $desc, $images, $price, $linkIdx]) {
            $catalogId = Helpers::uid('cat');

            DB::insert(
                'INSERT INTO catalogs (id, workspace_id, name, catalog_ref, channel_code, status, description, image_count, price, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$catalogId, $wsId, $name, $ref, $channel, $status, $desc, $images, $price, $owner]
            );

            foreach ([['S', 'Red'], ['M', 'Teal'], ['L', 'Mustard']] as $v => [$size, $colour]) {
                $linked = in_array($v, $linkIdx, true) ? $pick($v) : null;

                DB::insert(
                    'INSERT INTO catalog_variants (id, workspace_id, catalog_id, sku, product_id, size, colour, price)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        Helpers::uid('cvr'), $wsId, $catalogId,
                        $ref . '-' . strtoupper($size),
                        $linked->id ?? null,
                        $size, $colour, $price,
                    ]
                );
            }
        }
    }

    /* ---------------- unmapped SKUs (for the Mapping screen) ---------------- */

    /**
     * Order lines whose SKU never resolved to a product — the exact mess the
     * mapping screen exists to clean up. Four are mangled spellings of real
     * SKUs so the fuzzy matcher has something to score highly; the fifth is
     * genuinely unknown, so "No close match" is represented too.
     */
    private function seedUnmappedOrders(string $wsId): void
    {
        $existing = (int) DB::selectOne(
            'SELECT COUNT(*) AS n FROM orders WHERE workspace_id = ? AND product_id IS NULL',
            [$wsId]
        )->n;

        if ($existing > 0) {
            return;
        }

        $real = DB::select(
            "SELECT sku FROM products WHERE workspace_id = ? AND status = 'active' ORDER BY sku LIMIT 4",
            [$wsId]
        );

        $mangled = [];
        foreach ($real as $p) {
            // Same identity, different punctuation and case — the collision the
            // matcher normalises away.
            $mangled[] = str_replace('-', '_', strtolower($p->sku));
        }
        $mangled[] = 'DUP-CHIFF-01-2PC';   // nothing in the catalogue resembles this

        /* The "MSHX" prefix is load-bearing, not decoration. Sub-order ids are
           the key the importer matches settlements and returns on, and two
           ranges are already spoken for: ZenvorySeeder writes MSH71000 upward,
           and samples/*.csv — which tests/smoke.php imports and then asserts
           exact updated/skipped counts against — owns MSH90001-MSH99999.
           A plain numeric id here would be silently claimed by that import and
           break those assertions, so this range is deliberately unreachable by
           any `MSH<digits>` fixture. */
        $seq = 0;
        foreach ($mangled as $i => $sku) {
            // Several lines each, so seen_count is meaningful on the mapping table.
            for ($n = 0; $n < 3 - ($i % 2); $n++) {
                DB::insert(
                    "INSERT INTO orders (id, workspace_id, marketplace, sub_order_id, order_date, sku, product_id,
                                         product_name, qty, size, state, status, selling_price, payment_status)
                     VALUES (?, ?, 'meesho', ?, ?, ?, NULL, ?, 1, 'M', 'Gujarat', 'delivered', ?, 'pending')",
                    [
                        Helpers::uid('ord'), $wsId, 'MSHX' . str_pad((string) (++$seq), 4, '0', STR_PAD_LEFT),
                        Helpers::daysAgo(2 + $i * 3 + $n), $sku,
                        'Unmapped listing ' . strtoupper($sku), 499 + $i * 50,
                    ]
                );
            }
        }
    }

    private function has(string $table, string $wsId): bool
    {
        return (int) DB::selectOne(
            "SELECT COUNT(*) AS n FROM {$table} WHERE workspace_id = ?",
            [$wsId]
        )->n > 0;
    }
}

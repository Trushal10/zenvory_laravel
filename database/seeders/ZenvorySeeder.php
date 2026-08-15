<?php

namespace Database\Seeders;

use App\Services\ReconcileService;
use App\Services\StockService;
use App\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * A realistic demo workspace so every module has data on first run.
 * Port of the Express build's src/db/seed.js.
 *
 *   owner   demo@zenvory.app / demo1234
 *   admin   asha@zenvory.app / demo1234
 *   manager ravi@zenvory.app / demo1234
 *   staff   kiran@zenvory.app / demo1234
 *   viewer  audit@zenvory.app / demo1234
 *
 * The RNG below is a deliberate, faithful reproduction of the JavaScript one —
 * see rnd() for why it works in floating point rather than integers.
 */
class ZenvorySeeder extends Seeder
{
    /** Deterministic RNG state, so the demo workspace is stable across runs. */
    private float $s = 42.0;

    /**
     * The JS original was:
     *     let s = 42;
     *     const rnd = () => ((s = (s * 1103515245 + 12345) % 2 ** 31) / 2 ** 31);
     *
     * `s * 1103515245` reaches ~2^61, well past Number.MAX_SAFE_INTEGER, so
     * JavaScript was already doing this in IEEE-754 doubles with the attendant
     * precision loss — and the demo data depends on that exact sequence. PHP
     * floats are the same doubles and fmod() is what JS's % does on numbers, so
     * keeping the state as a float here reproduces the stream bit for bit.
     * Doing this "properly" with integers would produce different, though
     * equally valid, demo data.
     */
    private function rnd(): float
    {
        $this->s = fmod($this->s * 1103515245 + 12345, 2 ** 31);

        return $this->s / (2 ** 31);
    }

    private function pick(array $arr)
    {
        return $arr[(int) floor($this->rnd() * count($arr))];
    }

    private function between(int $a, int $b): int
    {
        return $a + (int) floor($this->rnd() * ($b - $a + 1));
    }

    public function run(): void
    {
        if (DB::selectOne("SELECT id FROM users WHERE email = 'demo@zenvory.app'")) {
            $this->command?->info('Seed already applied — drop and recreate the zenvory database to reseed.');

            return;
        }

        $wsId = Helpers::uid('ws');

        /* An established business, so the setup wizard is already behind it:
           setup_completed = 1 keeps the demo login out of the gate. est_fee_rate
           is left at the 0.22 column default — every P&L figure in the demo
           depends on it. */
        DB::insert(
            "INSERT INTO workspaces (id, name, legal_name, gstin, address, city, state, plan, sku_limit,
               marketplaces, setup_completed, setup_step, completed_at)
             VALUES (?, 'Meera Textiles', 'Meera Textiles LLP', '24ABCDE1234F1Z5', 'GIDC Estate, Surat, Gujarat',
               'Surat', 'Gujarat', 'growth', 500, 'meesho,flipkart,amazon', 1, 3, NOW())",
            [$wsId]
        );

        $users = [
            ['Meera Shah', 'demo@zenvory.app', 'owner'],
            ['Asha Patel', 'asha@zenvory.app', 'admin'],
            ['Ravi Kumar', 'ravi@zenvory.app', 'manager'],
            ['Kiran Joshi', 'kiran@zenvory.app', 'staff'],
            ['Audit Desk', 'audit@zenvory.app', 'viewer'],
        ];

        // cost 10, as bcryptjs used — so a hash written here verifies under either stack
        $hash = password_hash('demo1234', PASSWORD_BCRYPT, ['cost' => 10]);
        $userIds = [];

        foreach ($users as [$name, $email, $role]) {
            $id = Helpers::uid('usr');
            $userIds[$role] = $id;
            DB::insert(
                "INSERT INTO users (id, workspace_id, name, email, password_hash, role, status) VALUES (?, ?, ?, ?, ?, ?, 'active')",
                [$id, $wsId, $name, $email, $hash, $role]
            );
        }

        /* ---------------- products ---------------- */
        $catalog = [
            ['KUR-AQUA-M', 'Aqua Block-Print Cotton Kurti', 'Kurtis', 182, 8, 289],
            ['KUR-ROSE-L', 'Rose Handloom Kurti', 'Kurtis', 195, 8, 315],
            ['KUR-MUST-S', 'Mustard A-Line Kurti', 'Kurtis', 170, 8, 279],
            ['SAR-NAVY-01', 'Navy Georgette Saree', 'Sarees', 260, 12, 449],
            ['SAR-TEAL-02', 'Teal Silk-Blend Saree', 'Sarees', 340, 12, 599],
            ['SAR-PEACH-03', 'Peach Daily-Wear Saree', 'Sarees', 210, 12, 359],
            ['LEG-BLK-FREE', 'Black Ankle Leggings', 'Leggings', 88, 5, 169],
            ['LEG-WHT-FREE', 'White Ankle Leggings', 'Leggings', 88, 5, 169],
            ['DUP-MULTI-01', 'Multicolour Chiffon Dupatta', 'Dupattas', 62, 4, 139],
            ['DUP-GOLD-02', 'Gold Tissue Dupatta', 'Dupattas', 95, 4, 199],
            ['BED-FLORAL-D', 'Floral Double Bedsheet Set', 'Home', 240, 15, 429],
            ['BED-GEO-D', 'Geometric Double Bedsheet Set', 'Home', 255, 15, 459],
            ['CUS-VELVET-5', 'Velvet Cushion Covers (5 pc)', 'Home', 150, 10, 299],
            ['NIT-PRINT-XL', 'Printed Cotton Nighty XL', 'Nightwear', 130, 7, 249],
            ['NIT-SOLID-L', 'Solid Cotton Nighty L', 'Nightwear', 122, 7, 239],
            ['TOP-CRP-M', 'Crepe Casual Top M', 'Tops', 105, 6, 219],
            ['TOP-RAYON-L', 'Rayon Printed Top L', 'Tops', 112, 6, 229],
            ['PAL-FLARE-28', 'Flared Palazzo 28', 'Bottoms', 128, 6, 249],
            ['PAL-STR-30', 'Straight Palazzo 30', 'Bottoms', 128, 6, 249],
            // deliberately loss-making SKU (cost too high vs price)
            ['SAR-BANARSI-X', 'Banarasi Look Saree', 'Sarees', 410, 14, 459],
            ['KID-FROCK-4Y', 'Kids Party Frock 4Y', 'Kids', 160, 8, 329],
            ['KID-TEE-6Y', 'Kids Graphic Tee 6Y', 'Kids', 70, 4, 149],
            ['MAT-YOGA-6MM', 'Yoga Mat 6mm', 'Fitness', 210, 12, 399],
            ['BAG-TOTE-CNV', 'Canvas Tote Bag', 'Bags', 90, 5, 189],
        ];

        $productIds = [];
        foreach ($catalog as [$sku, $name, $category, $cost, $pack, $price]) {
            $id = Helpers::uid('prd');
            $productIds[$sku] = ['id' => $id, 'price' => $price, 'name' => $name];

            DB::insert(
                'INSERT INTO products (id, workspace_id, sku, name, category, cost_price, packaging_cost, gst_rate, barcode, batch_no, reorder_point, stock_qty)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 5, ?, ?, ?, 0)',
                [
                    $id, $wsId, $sku, $name, $category, $cost, $pack,
                    '890' . $this->between(1000000000, 9999999999),
                    'B' . $this->between(101, 130),
                    $this->pick([8, 10, 12, 15]),
                ]
            );

            StockService::move($wsId, $id, 'opening', $this->between(25, 140), [
                'note' => 'Opening stock',
                'userId' => $userIds['owner'],
            ]);
        }

        /* ---------------- orders across 90 days ---------------- */
        $STATES = ['Maharashtra', 'Uttar Pradesh', 'Gujarat', 'Karnataka', 'Bihar', 'West Bengal', 'Tamil Nadu', 'Rajasthan', 'Telangana', 'Delhi'];
        $RETURN_REASONS = ['Size issue', 'Different from photo', 'Quality not as expected', 'Ordered by mistake', 'Colour mismatch', 'Damaged on arrival'];

        $skus = array_keys($productIds);
        $orderSeq = 71000;
        $nowTs = time();

        $INS_ORDER =
            "INSERT INTO orders (id, workspace_id, marketplace, sub_order_id, order_date, sku, product_id, product_name, qty, size, state, status,
               selling_price, payment_status, settlement_amount, settlement_date, fees_total, stock_applied)
             VALUES (?, ?, 'meesho', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)";
        $INS_RETURN =
            'INSERT INTO returns (id, workspace_id, order_id, sub_order_id, sku, qty, return_type, reason, awb, initiated_date, expected_date,
               received_date, condition_ok, restocked, status, matched)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)';
        $INS_CLAIM =
            'INSERT INTO claims (id, workspace_id, order_id, return_id, sub_order_id, type, amount, recovered, status, deadline, filed_at, resolved_at, ticket_ref, notes, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';

        for ($d = 90; $d >= 0; $d--) {
            $dayTs = $nowTs - ($d * 86400);
            $dateStr = gmdate('Y-m-d', $dayTs);
            $weekendBoost = in_array((int) gmdate('w', $dayTs), [0, 6], true) ? 3 : 0;
            $n = $this->between(4, 9) + $weekendBoost + (int) floor((90 - $d) / 30); // gentle growth

            for ($i = 0; $i < $n; $i++) {
                $sku = $this->pick($skus);
                $p = $productIds[$sku];
                $qty = $this->rnd() < 0.9 ? 1 : 2;
                $gross = $p['price'] * $qty;
                $subId = 'MSH' . $orderSeq++;
                $roll = $this->rnd();
                $lossy = $sku === 'SAR-BANARSI-X';

                // status mix: 62% delivered, 12% shipped (recent), 9% customer return,
                // 8% rto, 5% cancelled, 4% exchange
                if ($d <= 4 && $roll < 0.5) {
                    $status = 'shipped';
                } elseif ($roll < 0.62) {
                    $status = 'delivered';
                } elseif ($roll < 0.71 || ($lossy && $roll < 0.8)) {
                    $status = 'return';
                } elseif ($roll < 0.79) {
                    $status = 'rto';
                } elseif ($roll < 0.84) {
                    $status = 'cancelled';
                } elseif ($roll < 0.88) {
                    $status = 'exchange';
                } else {
                    $status = 'delivered';
                }

                $feeRate = 0.16 + $this->rnd() * 0.1; // 16–26%
                $settled = $status !== 'cancelled' && $d > 7 && $this->rnd() < 0.92;

                $settlement = null;
                $fees = null;
                $settleDate = null;

                if ($settled) {
                    $settleDate = Helpers::addDays($dateStr, $this->between(7, 12));
                    if ($status === 'return' || $status === 'rto') {
                        // reverse-shipping style deduction
                        $settlement = -Helpers::round2($gross * ($status === 'rto' ? 0.04 : 0.09));
                        $fees = Helpers::round2($gross * 0.05);
                    } else {
                        $fees = Helpers::round2($gross * $feeRate);
                        $settlement = Helpers::round2($gross - $fees);
                    }
                }

                $orderId = Helpers::uid('ord');
                DB::insert($INS_ORDER, [
                    $orderId, $wsId, $subId, $dateStr, $sku, $p['id'], $p['name'], $qty,
                    $this->pick(['S', 'M', 'L', 'XL', 'Free']), $this->pick($STATES),
                    $status === 'shipped' ? 'shipped' : $status,
                    $gross, $settled ? 'settled' : 'pending', $settlement, $settleDate, $fees,
                ]);

                if ($status !== 'cancelled') {
                    StockService::move($wsId, $p['id'], 'sale', -$qty, ['ref' => $subId]);
                } else {
                    DB::update('UPDATE orders SET stock_applied = 0 WHERE id = ?', [$orderId]);
                }

                // returns lifecycle
                if ($status === 'return' || $status === 'rto') {
                    $initiated = Helpers::addDays($dateStr, $this->between(3, 7));
                    $expected = Helpers::addDays($initiated, $this->between(6, 12));
                    $retRoll = $this->rnd();
                    $retId = Helpers::uid('ret');

                    if ($retRoll < 0.68) {
                        // received back (mostly fine, some damaged)
                        $ok = $this->rnd() < 0.85 ? 1 : 0;
                        DB::insert($INS_RETURN, [
                            $retId, $wsId, $orderId, $subId, $sku, $qty, $status === 'rto' ? 'rto' : 'customer',
                            $status === 'rto' ? 'Undelivered — returned to origin' : $this->pick($RETURN_REASONS),
                            'AWB' . $this->between(10000000, 99999999), $initiated, $expected,
                            Helpers::addDays($expected, $this->between(-2, 3)), $ok, $ok, 'received',
                        ]);

                        if ($ok) {
                            StockService::move($wsId, $p['id'], 'return_in', $qty, [
                                'ref' => $subId,
                                'note' => 'Return received',
                            ]);
                        }

                        if (!$ok && $this->rnd() < 0.7) {
                            $claimId = Helpers::uid('clm');
                            $paid = $this->rnd() < 0.5;
                            DB::insert($INS_CLAIM, [
                                $claimId, $wsId, $orderId, $retId, $subId,
                                $this->pick(['damaged', 'wrong_item']),
                                Helpers::round2($gross * 0.9),
                                $paid ? Helpers::round2($gross * (0.6 + $this->rnd() * 0.3)) : null,
                                $paid ? 'paid' : $this->pick(['filed', 'approved', 'rejected']),
                                Helpers::addDays($expected, 7),
                                Helpers::addDays($expected, $this->between(1, 3)),
                                $paid ? Helpers::addDays($expected, $this->between(6, 15)) : null,
                                'TKT' . $this->between(400000, 499999),
                                'Item came back damaged/incorrect — claim raised with marketplace support.',
                                $userIds['manager'],
                            ]);
                            DB::update('UPDATE returns SET claim_id = ?, status = ? WHERE id = ?', [
                                $claimId, $paid ? 'resolved' : 'disputed', $retId,
                            ]);
                        }
                    } elseif ($retRoll < 0.9 || $d < 12) {
                        // still in transit (reconciliation will mark old ones missing)
                        DB::insert($INS_RETURN, [
                            $retId, $wsId, $orderId, $subId, $sku, $qty, $status === 'rto' ? 'rto' : 'customer',
                            $status === 'rto' ? 'Undelivered — returned to origin' : $this->pick($RETURN_REASONS),
                            'AWB' . $this->between(10000000, 99999999), $initiated, $expected,
                            null, null, 0, 'in_transit',
                        ]);
                    } else {
                        // vanished — claimable / claimed
                        DB::insert($INS_RETURN, [
                            $retId, $wsId, $orderId, $subId, $sku, $qty, $status === 'rto' ? 'rto' : 'customer',
                            $this->pick($RETURN_REASONS),
                            'AWB' . $this->between(10000000, 99999999), $initiated, $expected,
                            null, null, 0, 'missing',
                        ]);

                        if ($this->rnd() < 0.55) {
                            $claimId = Helpers::uid('clm');
                            $paid = $this->rnd() < 0.45;
                            DB::insert($INS_CLAIM, [
                                $claimId, $wsId, $orderId, $retId, $subId, 'missing_return',
                                Helpers::round2($gross),
                                $paid ? Helpers::round2($gross * (0.7 + $this->rnd() * 0.3)) : null,
                                $paid ? 'paid' : $this->pick(['draft', 'filed', 'filed', 'approved']),
                                Helpers::addDays($expected, 7),
                                Helpers::addDays($expected, $this->between(1, 4)),
                                $paid ? Helpers::addDays($expected, $this->between(8, 18)) : null,
                                'TKT' . $this->between(400000, 499999),
                                'Return never arrived back — recovery claim.',
                                $userIds['manager'],
                            ]);
                            DB::update('UPDATE returns SET claim_id = ? WHERE id = ?', [$claimId, $retId]);
                        }
                    }
                }
            }
        }

        /* ---------------- jobworks ---------------- */
        $vendors = [
            ['Shakti Stitching Works', 'stitching'],
            ['Prints4U Karigar', 'printing'],
            ['Om Packaging Unit', 'packing'],
        ];

        for ($i = 0; $i < 7; $i++) {
            [$vendor, $work] = $this->pick($vendors);
            $sku = $this->pick($skus);
            $p = $productIds[$sku];
            $sent = $this->between(30, 120);
            $doneRoll = $this->rnd();
            $received = $doneRoll < 0.4 ? $sent : ($doneRoll < 0.75 ? $this->between(5, $sent - 5) : 0);
            $status = $received >= $sent ? 'completed' : ($received > 0 ? 'partial' : 'open');

            DB::insert(
                'INSERT INTO jobworks (id, workspace_id, vendor, work_type, product_id, qty_sent, qty_received, rate, due_date, status, notes, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, DATE_SUB(NOW(), INTERVAL ? DAY))',
                [
                    Helpers::uid('job'), $wsId, $vendor, $work, $p['id'], $sent, $received,
                    $this->between(6, 22), Helpers::addDays(null, $this->between(-5, 20)), $status,
                    'Batch job for ' . $sku, $userIds['manager'], $this->between(2, 40),
                ]
            );
        }

        /* ---------------- reconcile → alerts ---------------- */
        $ws = DB::selectOne('SELECT * FROM workspaces WHERE id = ?', [$wsId]);
        $recon = ReconcileService::run($ws);

        $counts = [
            'orders' => (int) DB::selectOne('SELECT COUNT(*) n FROM orders WHERE workspace_id = ?', [$wsId])->n,
            'returns' => (int) DB::selectOne('SELECT COUNT(*) n FROM returns WHERE workspace_id = ?', [$wsId])->n,
            'claims' => (int) DB::selectOne('SELECT COUNT(*) n FROM claims WHERE workspace_id = ?', [$wsId])->n,
            'products' => count($catalog),
        ];

        $this->command?->info('Seeded Meera Textiles: ' . json_encode($counts) . ' reconciliation: ' . json_encode($recon));
        $this->command?->info('Sign in with demo@zenvory.app / demo1234 (owner). Also: asha (admin), ravi (manager), kiran (staff), audit (viewer) @zenvory.app.');
    }
}

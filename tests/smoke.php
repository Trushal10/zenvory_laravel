<?php

/**
 * End-to-end smoke test — a port of the Express build's test/smoke.mjs.
 *
 *   php tests/smoke.php
 *
 * Walks every module against a live server: auth, RBAC, the import pipeline,
 * orders, returns, claims, inventory, job works, P&L, alerts, team, settings and
 * the CSV exports. Every assertion below is the one the Node suite made, so a
 * green run here means the Laravel API answers exactly what the React client
 * used to be handed.
 *
 * Isolation: the suite gets its own database, dropped and recreated on every
 * run, then migrated and seeded from scratch. Nothing touches the `zenvory`
 * database the app itself uses.
 */

$root = dirname(__DIR__);
$port = 4321;
$base = "http://127.0.0.1:{$port}/api/v1";
$testDb = getenv('TEST_DB_NAME') ?: 'zenvory_test';

$dbHost = getenv('DB_HOST') ?: '127.0.0.1';
$dbPort = getenv('DB_PORT') ?: '3306';
$dbUser = getenv('DB_USERNAME') ?: 'root';
$dbPass = getenv('DB_PASSWORD') ?: '';

/* ------------------------------------------------------------------ *
 *  Bootstrap: fresh database, migrated and seeded
 * ------------------------------------------------------------------ */

echo "Preparing {$testDb}…\n";

$pdo = new PDO("mysql:host={$dbHost};port={$dbPort}", $dbUser, $dbPass);
$pdo->exec("DROP DATABASE IF EXISTS `{$testDb}`");
$pdo->exec("CREATE DATABASE `{$testDb}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo = null;

// An OS environment variable wins over .env (Laravel loads it immutably), so
// this is all it takes to point artisan at the scratch database.
$envPrefix = stripos(PHP_OS_FAMILY, 'Windows') === 0
    ? "set \"DB_DATABASE={$testDb}\" && "
    : "DB_DATABASE={$testDb} ";

$run = static function (string $cmd) use ($root, $envPrefix): void {
    exec("cd " . escapeshellarg($root) . " && {$envPrefix}{$cmd} 2>&1", $out, $code);
    if ($code !== 0) {
        echo implode("\n", $out) . "\n";
        exit("\nBootstrap step failed: {$cmd}\n");
    }
};

$run('php artisan migrate --force');
$run('php artisan db:seed --force');

/* ------------------------------------------------------------------ *
 *  Server
 * ------------------------------------------------------------------ */

$descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$server = proc_open(
    "{$envPrefix}php artisan serve --port={$port}",
    $descriptors,
    $pipes,
    $root
);

register_shutdown_function(static function () use (&$server, &$pipes) {
    foreach ($pipes as $p) {
        if (is_resource($p)) {
            fclose($p);
        }
    }
    if (is_resource($server)) {
        // artisan serve spawns a child php process; killing the group is what
        // actually frees the port on Windows.
        $status = proc_get_status($server);
        if (stripos(PHP_OS_FAMILY, 'Windows') === 0) {
            exec("taskkill /F /T /PID {$status['pid']} 2>NUL");
        }
        proc_terminate($server);
        proc_close($server);
    }
});

for ($i = 0; $i < 60; $i++) {
    $probe = @file_get_contents("http://127.0.0.1:{$port}/api/health");
    if ($probe !== false) {
        break;
    }
    usleep(250000);
}

/* ------------------------------------------------------------------ *
 *  Harness
 * ------------------------------------------------------------------ */

$passed = 0;
$failed = 0;
$failures = [];

$ok = static function (string $name, bool $cond, string $extra = '') use (&$passed, &$failed, &$failures): void {
    if ($cond) {
        $passed++;
        echo "  \u{2713} {$name}" . ($extra ? " — {$extra}" : '') . "\n";
    } else {
        $failed++;
        $failures[] = $name;
        echo "  \u{2717} {$name}" . ($extra ? " — {$extra}" : '') . "\n";
    }
};

/** One API call. Returns ['status' => int, 'json' => array|null, 'text' => string]. */
$api = static function (string $method, string $url, array $opts = []) use ($base): array {
    $ch = curl_init($base . $url);

    $headers = ['Accept: application/json'];
    if (!empty($opts['token'])) {
        $headers[] = 'Authorization: Bearer ' . $opts['token'];
    }

    if (isset($opts['body'])) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($opts['body']));
    } elseif (isset($opts['form'])) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $opts['form']); // multipart, boundary set by curl
    }

    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 120,
    ]);

    $text = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return ['status' => $status, 'json' => json_decode($text, true), 'text' => $text];
};

/** A multipart body for the import endpoint. */
$csvForm = static function (string $kind, string $file): array {
    return ['kind' => $kind, 'file' => new CURLFile($file, 'text/csv', basename($file))];
};

$samples = $root . '/samples';

try {
    echo "\nAuth & sessions\n";

    $bad = $api('POST', '/auth/login', ['body' => ['email' => 'demo@zenvory.app', 'password' => 'wrong']]);
    $ok('rejects a wrong password', $bad['status'] === 401);

    $owner = $api('POST', '/auth/login', ['body' => ['email' => 'demo@zenvory.app', 'password' => 'demo1234']])['json'];
    $ok('owner signs in', !empty($owner['token']), $owner['user']['role'] ?? '');

    $viewer = $api('POST', '/auth/login', ['body' => ['email' => 'audit@zenvory.app', 'password' => 'demo1234']])['json'];
    $staff = $api('POST', '/auth/login', ['body' => ['email' => 'kiran@zenvory.app', 'password' => 'demo1234']])['json'];

    $me = $api('GET', '/auth/me', ['token' => $owner['token']]);
    $ok(
        '/me returns workspace + plan usage',
        ($me['json']['workspace']['plan_info']['key'] ?? null) === 'growth' && ($me['json']['workspace']['sku_count'] ?? 0) > 0
    );

    $reg = $api('POST', '/auth/register', ['body' => [
        'name' => 'New Seller', 'email' => 'new@x.dev', 'password' => 'password8', 'business_name' => 'Fresh Store',
    ]]);
    $ok(
        'register creates a free workspace + owner',
        $reg['status'] === 201 && $reg['json']['workspace']['plan'] === 'free' && $reg['json']['workspace']['sku_limit'] === 30
    );

    echo "\nRBAC\n";

    $denied = $api('POST', '/uploads', ['token' => $viewer['token'], 'form' => $csvForm('orders', "{$samples}/orders_sample.csv")]);
    $ok('viewer cannot import data', $denied['status'] === 403);

    $deniedTeam = $api('POST', '/workspace/team/invite', ['token' => $staff['token'], 'body' => ['name' => 'X', 'email' => 'x@x.dev', 'role' => 'staff']]);
    $ok('staff cannot manage the team', $deniedTeam['status'] === 403);

    $deniedPlan = $api('POST', '/workspace/plan', ['token' => $viewer['token'], 'body' => ['plan' => 'scale']]);
    $ok('only the owner touches billing', $deniedPlan['status'] === 403);

    echo "\nImport pipeline (orders → payments → returns)\n";

    $stage = $api('POST', '/uploads', ['token' => $owner['token'], 'form' => $csvForm('orders', "{$samples}/orders_sample.csv")]);
    $ok(
        'orders report parses + auto-maps headers',
        $stage['status'] === 201 && !empty($stage['json']['mapping']['sub_order_id']) && !empty($stage['json']['mapping']['selling_price'])
    );
    $ok(
        'bad rows are caught with line numbers',
        ($stage['json']['rowsFailed'] ?? null) === 2 && count($stage['json']['errors'] ?? []) === 2
    );

    $commit = $api('POST', "/uploads/{$stage['json']['uploadId']}/commit", ['token' => $owner['token']]);
    $ok('commit imports valid rows + auto-creates new SKUs', ($commit['json']['imported'] ?? null) === 5, json_encode(['imported' => $commit['json']['imported'] ?? null]));

    $recommit = $api('POST', "/uploads/{$stage['json']['uploadId']}/commit", ['token' => $owner['token']]);
    $ok('double-commit is blocked', $recommit['status'] === 409);

    $pay = $api('POST', '/uploads', ['token' => $owner['token'], 'form' => $csvForm('payments', "{$samples}/payments_sample.csv")]);
    $payCommit = $api('POST', "/uploads/{$pay['json']['uploadId']}/commit", ['token' => $owner['token']]);
    $ok(
        'payments merge into orders; orphans flagged',
        ($payCommit['json']['updated'] ?? null) === 3 && ($payCommit['json']['skipped'] ?? null) === 1,
        json_encode(['updated' => $payCommit['json']['updated'] ?? null, 'skipped' => $payCommit['json']['skipped'] ?? null])
    );

    $ret = $api('POST', '/uploads', ['token' => $owner['token'], 'form' => $csvForm('returns', "{$samples}/returns_sample.csv")]);
    $retCommit = $api('POST', "/uploads/{$ret['json']['uploadId']}/commit", ['token' => $owner['token']]);
    $ok('returns import + match to orders', ($retCommit['json']['imported'] ?? null) === 2);

    $o1 = $api('GET', '/orders?q=MSH90001', ['token' => $owner['token']])['json']['items'][0] ?? null;
    $ok(
        'order timeline reflects settlement + return',
        $o1 && $o1['payment_status'] === 'settled' && $o1['status'] === 'return' && $o1['settlement_amount'] === 226.4,
        json_encode(['settlement' => $o1['settlement_amount'] ?? null])
    );

    $newSku = $api('GET', '/products?q=NEW-SCARF-01', ['token' => $owner['token']])['json']['items'][0] ?? null;
    $ok('unknown SKU from report auto-created', $newSku && $newSku['auto_created'] === 1);

    echo "\nOrders module\n";

    $orders = $api('GET', '/orders?status=rto&limit=5&sort=order_date&dir=asc', ['token' => $owner['token']])['json'];
    $allRto = array_reduce($orders['items'], static fn ($acc, $x) => $acc && $x['status'] === 'rto', true);
    $ok('filter + sort + status tallies', $allRto && ($orders['statusCounts']['rto'] ?? 0) > 0);

    $search = $api('GET', '/orders?q=SAR-BANARSI-X', ['token' => $owner['token']])['json'];
    $allSku = array_reduce($search['items'], static fn ($acc, $x) => $acc && $x['sku'] === 'SAR-BANARSI-X', true);
    $ok('search by SKU', count($search['items']) > 0 && $allSku);

    $exp = $api('GET', '/orders/export?status=delivered', ['token' => $owner['token']]);
    $ok('CSV export streams', str_starts_with($exp['text'], 'Sub-order ID,') && count(explode("\n", $exp['text'])) > 10);

    $expDenied = $api('GET', '/orders/export', ['token' => $staff['token']]);
    $ok('staff cannot export reports', $expDenied['status'] === 403);

    echo "\nReturns lifecycle\n";

    $inTransit = $api('GET', '/returns?status=in_transit&limit=1', ['token' => $owner['token']])['json']['items'][0];
    $received = $api('POST', "/returns/{$inTransit['id']}/receive", ['token' => $staff['token'], 'body' => ['condition_ok' => true, 'restock' => true]]);
    $ok(
        'staff marks a return received (+restock)',
        ($received['json']['item']['status'] ?? null) === 'received' && ($received['json']['item']['restocked'] ?? null) === 1
    );

    $missing = $api('GET', '/returns?status=missing&limit=1', ['token' => $owner['token']])['json']['items'][0];
    $claimFromReturn = $api('POST', "/returns/{$missing['id']}/claim", ['token' => $owner['token'], 'body' => []]);
    $ok(
        'missing return → one-click claim',
        $claimFromReturn['status'] === 201 && ($claimFromReturn['json']['claim']['type'] ?? null) === 'missing_return'
    );

    $dupClaim = $api('POST', "/returns/{$missing['id']}/claim", ['token' => $owner['token'], 'body' => []]);
    $ok('duplicate claims blocked', $dupClaim['status'] === 409);

    $patterns = $api('GET', '/returns/patterns', ['token' => $owner['token']])['json'];
    $lastRate = count($patterns['items']) ? end($patterns['items'])['return_rate'] : 0;
    $ok(
        'return-pattern detection ranks risky SKUs',
        count($patterns['items']) > 0 && $patterns['items'][0]['return_rate'] >= $lastRate
    );

    echo "\nClaims pipeline\n";

    $c = $claimFromReturn['json']['claim'];
    $filed = $api('PATCH', "/claims/{$c['id']}", ['token' => $owner['token'], 'body' => ['status' => 'filed', 'ticket_ref' => 'TKT-777']]);
    $ok('draft → filed', ($filed['json']['item']['status'] ?? null) === 'filed' && !empty($filed['json']['item']['filed_at']));

    $skip = $api('PATCH', "/claims/{$c['id']}", ['token' => $owner['token'], 'body' => ['status' => 'paid']]);
    $ok('illegal jump filed → paid blocked', $skip['status'] === 409);

    $api('PATCH', "/claims/{$c['id']}", ['token' => $owner['token'], 'body' => ['status' => 'approved']]);
    $paid = $api('PATCH', "/claims/{$c['id']}", ['token' => $owner['token'], 'body' => ['status' => 'paid', 'recovered' => 199]]);
    $ok('approved → paid records recovery + resolves return', ($paid['json']['item']['recovered'] ?? null) === 199);

    echo "\nInventory\n";

    $prod = $api('GET', '/products?q=KUR-AQUA-M', ['token' => $owner['token']])['json']['items'][0];
    $adj = $api('POST', "/products/{$prod['id']}/adjust", ['token' => $staff['token'], 'body' => ['qty' => 25, 'note' => 'GRN #88']]);
    $ok('stock adjustment + ledger', ($adj['json']['item']['stock_qty'] ?? null) === $prod['stock_qty'] + 25);

    $over = $api('POST', "/products/{$prod['id']}/adjust", ['token' => $staff['token'], 'body' => ['qty' => -99999]]);
    $ok('negative stock blocked', $over['status'] === 409);

    $detail = $api('GET', "/products/{$prod['id']}", ['token' => $owner['token']])['json'];
    $ok('movement history readable', count($detail['movements']) > 0 && $detail['movements'][0]['type'] === 'adjust');

    $createDenied = $api('POST', '/products', ['token' => $staff['token'], 'body' => ['sku' => 'X1', 'name' => 'X']]);
    $ok('staff cannot create products', $createDenied['status'] === 403);

    $restock = $api('GET', '/products/restock-suggestions', ['token' => $owner['token']])['json'];
    $ok('restock suggestions computed', is_array($restock['items'] ?? null));

    echo "\nJob works\n";

    $jw = $api('POST', '/jobworks', ['token' => $owner['token'], 'body' => [
        'vendor' => 'Test Karigar', 'work_type' => 'stitching', 'product_id' => $prod['id'],
        'qty_sent' => 10, 'rate' => 12, 'deduct_stock' => true,
    ]]);
    $ok('job created with stock deduction', $jw['status'] === 201);

    $jwRecv = $api('POST', "/jobworks/{$jw['json']['item']['id']}/receive", ['token' => $owner['token'], 'body' => ['qty' => 6]]);
    $ok(
        'partial receive → status partial + stock back',
        ($jwRecv['json']['item']['status'] ?? null) === 'partial' && ($jwRecv['json']['item']['qty_received'] ?? null) === 6
    );

    $jwOver = $api('POST', "/jobworks/{$jw['json']['item']['id']}/receive", ['token' => $owner['token'], 'body' => ['qty' => 99]]);
    $ok('over-receive blocked', $jwOver['status'] === 409);

    echo "\nP&L + dashboard + alerts\n";

    $sum = $api('GET', '/pnl/summary?from=2000-01-01', ['token' => $owner['token']])['json']['summary'];
    $skuAgg = $api('GET', '/pnl/by-sku?from=2000-01-01', ['token' => $owner['token']])['json']['items'];
    $skuProfit = array_sum(array_column($skuAgg, 'profit'));
    $ok(
        'P&L aggregation paths agree (summary ≡ Σ by-SKU)',
        abs($sum['profit'] - $skuProfit) < 1,
        "profit ₹{$sum['profit']}"
    );

    $bySku = $api('GET', '/pnl/by-sku', ['token' => $owner['token']])['json']['items'];
    $last = end($bySku);
    $ok('loss SKU surfaces at the bottom', $last['profit'] < 0, $last['sku']);

    $dash = $api('GET', '/dashboard?days=30', ['token' => $owner['token']])['json'];
    $ok('dashboard aggregates in one call', !empty($dash['kpis']) && count($dash['waterfall']) === 6 && count($dash['trend']) > 20);

    $alerts = $api('GET', '/alerts?unread=1&limit=5', ['token' => $owner['token']])['json'];
    $ok('alert feed with unread count', $alerts['unread'] > 0 && count($alerts['items']) > 0);

    $scan = $api('POST', '/alerts/scan', ['token' => $owner['token']]);
    $ok('on-demand reconciliation runs', $scan['status'] === 200 && array_key_exists('missingReturns', $scan['json']['results'] ?? []));

    echo "\nTeam & settings & plan\n";

    $capped = $api('POST', '/workspace/team/invite', ['token' => $owner['token'], 'body' => ['name' => 'Sixth Seat', 'email' => 'sixth@x.dev', 'role' => 'staff']]);
    $ok('seat cap enforced on the current plan', $capped['status'] === 409);

    $plan = $api('POST', '/workspace/plan', ['token' => $owner['token'], 'body' => ['plan' => 'scale']]);
    $ok('plan upgrade lifts SKU limit + seats', ($plan['json']['workspace']['sku_limit'] ?? null) === 5000);

    $invite = $api('POST', '/workspace/team/invite', ['token' => $owner['token'], 'body' => ['name' => 'Packer Two', 'email' => 'packer2@x.dev', 'role' => 'staff']]);
    $ok('invite issues a join link', $invite['status'] === 201 && str_contains($invite['json']['invite_link'] ?? '', 'token='));

    $inviteToken = explode('token=', $invite['json']['invite_link'])[1];
    $accept = $api('POST', '/auth/accept-invite', ['body' => ['token' => $inviteToken, 'password' => 'welcome123']]);
    $ok('invitee sets password + gets session', !empty($accept['json']['token']) && ($accept['json']['user']['role'] ?? null) === 'staff');

    $roleChange = $api('PATCH', "/workspace/team/{$invite['json']['member']['id']}", ['token' => $owner['token'], 'body' => ['role' => 'viewer']]);
    $ok('role change applies', ($roleChange['json']['member']['role'] ?? null) === 'viewer');

    $settings = $api('PATCH', '/workspace', ['token' => $owner['token'], 'body' => ['return_window_days' => 10, 'low_stock_default' => 12]]);
    $ok('thresholds save', ($settings['json']['workspace']['return_window_days'] ?? null) === 10);

    $reports = $api('GET', '/reports', ['token' => $owner['token']])['json'];
    $ok('report catalog lists 7 exports', count($reports['items']) === 7);

    echo "\n{$passed} passed, {$failed} failed\n";
    if ($failures) {
        echo "Failed: " . implode('; ', $failures) . "\n";
    }
    exit($failed ? 1 : 0);
} catch (Throwable $e) {
    echo "Smoke test crashed: {$e->getMessage()}\n{$e->getTraceAsString()}\n";
    exit(1);
}

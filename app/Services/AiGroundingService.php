<?php

namespace App\Services;

use Anthropic\Client;
use App\Support\Helpers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The AI manager's two halves: the data snapshot, and the answer grounded in it.
 *
 * snapshot() reads the workspace's own numbers — nothing else ever reaches the
 * model, and nothing else is ever reasoned over. It is stored verbatim on the
 * assistant message so "What it sees" can prove which figures produced an
 * answer months later.
 *
 * answer() has a deterministic, rule-based analyst as its PRIMARY path. It
 * works with no API key at all, which is the documented default: a seller who
 * never sets one still gets real answers about real SKUs. Setting
 * config('zenvory.ai.key') upgrades the wording to Claude, grounded in the
 * identical snapshot — and any failure at all (network, auth, rate limit, an
 * empty reply) drops straight back to the analyst rather than surfacing a 500.
 */
class AiGroundingService
{
    /** The window every figure in the snapshot is measured over. */
    private const DAYS = 30;

    /** Used only when config('zenvory.ai.model') is missing or blank. */
    private const MODEL_FALLBACK = 'claude-opus-5';

    /**
     * maxTokens caps thinking AND response text together, and on claude-opus-5
     * thinking is ON whenever the request does not say otherwise. A budget sized
     * for the answer alone (the prompt asks for under 150 words — roughly 250
     * tokens) is therefore spent on thinking before a single word is written,
     * and the reply comes back empty. This is headroom, not spend: only the
     * tokens actually generated are billed.
     */
    private const MAX_TOKENS = 16000;

    /**
     * The question is a short read of a small JSON snapshot, and a seller is
     * waiting on the HTTP response — the cheapest, fastest rung is the right
     * one. Disabling thinking outright would be the other way to keep the reply
     * short, but on this model that risks internal tags leaking into the text.
     */
    private const EFFORT = 'low';

    /** Prior turns replayed to Claude. Enough for follow-ups, short enough to stay cheap. */
    private const HISTORY_TURNS = 10;

    /* ------------------------------------------------------------------ */
    /*  1. The snapshot                                                    */
    /* ------------------------------------------------------------------ */

    /**
     * Everything the answer is allowed to know, as a plain array.
     *
     * Economics come from PnlService so a profit figure quoted here is the same
     * rupee the P&L page shows — the AI manager must never invent a second
     * model of the same numbers.
     */
    public static function snapshot(string $wsId): array
    {
        $from = Helpers::daysAgo(self::DAYS);
        $to = gmdate('Y-m-d');

        $ws = DB::selectOne('SELECT * FROM workspaces WHERE id = ?', [$wsId]);
        $feeRate = PnlService::feeRateOf($ws);

        $totals = PnlService::summary($wsId, ['from' => $from], $feeRate);
        $bySku = PnlService::bySku($wsId, ['from' => $from], $feeRate); // already sorted by profit desc

        // Units moved per SKU in the window — lets a low-stock line say how fast
        // the thing actually sells instead of just how little is left.
        $units = [];
        foreach ($bySku as $s) {
            $units[(string) $s['sku']] = $s['units'];
        }

        [$best, $worst] = self::rankSkus($bySku);

        $lowStock = StockService::lowStockProducts($ws);
        $lowStockItems = array_map(static fn ($p) => [
            'sku' => $p->sku,
            'name' => $p->name,
            'stock_qty' => $p->stock_qty,
            'reorder_point' => $p->reorder_point ?? (int) $ws->low_stock_default,
            'sold_30d' => $units[(string) $p->sku] ?? 0,
        ], $lowStock);

        // Fastest movers first, then whatever has the least left: those are the
        // ones that actually run out.
        usort(
            $lowStockItems,
            static fn ($a, $b) => [$b['sold_30d'], $a['stock_qty']] <=> [$a['sold_30d'], $b['stock_qty']]
        );

        $claims = DB::selectOne(
            "SELECT SUM(CASE WHEN status IN ('draft','filed') THEN 1 ELSE 0 END) AS open_count,
                    COALESCE(SUM(CASE WHEN status IN ('draft','filed','approved') THEN amount ELSE 0 END),0) AS at_stake,
                    COALESCE(SUM(CASE WHEN status = 'paid' THEN COALESCE(recovered, amount) ELSE 0 END),0) AS recovered
             FROM claims WHERE workspace_id = ?",
            [$wsId]
        );

        $returns = DB::selectOne(
            "SELECT SUM(CASE WHEN status = 'missing' THEN 1 ELSE 0 END) AS missing,
                    SUM(CASE WHEN status = 'in_transit' THEN 1 ELSE 0 END) AS in_transit
             FROM returns WHERE workspace_id = ?",
            [$wsId]
        );

        // Cancelled lines never settle, so counting them as "awaiting payment"
        // would overstate what is actually owed.
        $pending = DB::selectOne(
            "SELECT COUNT(*) AS n, COALESCE(SUM(selling_price),0) AS gross
             FROM orders
             WHERE workspace_id = ? AND payment_status = 'pending'
               AND status <> 'cancelled' AND order_date >= ?",
            [$wsId, $from]
        );

        return [
            'generated_at' => Helpers::now(),
            'currency' => 'INR',
            'workspace' => ['name' => $ws->name ?? null],
            'period' => ['days' => self::DAYS, 'from' => $from, 'to' => $to],
            'totals' => [
                'orders' => (int) $totals['orders'],
                'units' => (int) $totals['units'],
                'delivered' => (int) $totals['delivered'],
                'returns' => (int) $totals['returns'],
                'rto' => (int) $totals['rto'],
                'cancelled' => (int) $totals['cancelled'],
                'gross' => $totals['gross'],
                'settlement' => $totals['settlement'],
                'fees' => $totals['fees'],
                'cogs' => $totals['cogs'],
                'packaging' => $totals['packaging'],
                'recovered' => $totals['recovered'],
                'profit' => $totals['profit'],
                'return_rate' => $totals['returnRate'],
                // Orders with no payout yet: their profit is an estimate, not a fact.
                'estimated_orders' => (int) $totals['estimatedCount'],
            ],
            'best_skus' => $best,
            'worst_skus' => $worst,
            'low_stock' => [
                'count' => count($lowStockItems),
                'items' => array_slice($lowStockItems, 0, 12),
            ],
            'claims' => [
                'open' => (int) ($claims->open_count ?? 0),
                'at_stake' => Helpers::round2($claims->at_stake ?? 0),
                'recovered' => Helpers::round2($claims->recovered ?? 0),
            ],
            'returns_open' => [
                'missing' => (int) ($returns->missing ?? 0),
                'in_transit' => (int) ($returns->in_transit ?? 0),
            ],
            'pending_settlement' => [
                'orders' => (int) ($pending->n ?? 0),
                'gross' => Helpers::round2($pending->gross ?? 0),
            ],
        ];
    }

    /**
     * Top five and bottom five by profit, with no SKU appearing in both.
     * $rows arrives sorted by profit descending (PnlService::bySku).
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>}
     */
    private static function rankSkus(array $rows): array
    {
        $trim = static fn (array $s) => [
            'sku' => $s['sku'],
            'name' => $s['name'],
            'orders' => $s['orders'],
            'units' => $s['units'],
            'settlement' => $s['settlement'],
            'profit' => $s['profit'],
            'margin_pct' => $s['marginPct'],
            'return_rate' => $s['returnRate'],
        ];

        $best = array_map($trim, array_slice($rows, 0, 5));
        $taken = array_map(static fn ($s) => (string) $s['sku'], $best);

        $worst = [];
        foreach (array_reverse($rows) as $s) {
            if (count($worst) >= 5) {
                break;
            }
            if (in_array((string) $s['sku'], $taken, true)) {
                continue;
            }
            $worst[] = $trim($s);
        }

        return [$best, $worst];
    }

    /* ------------------------------------------------------------------ */
    /*  2. The answer                                                      */
    /* ------------------------------------------------------------------ */

    /**
     * @param  array<int, array{role: string, content: string}>  $history  earlier turns, oldest first
     * @return array{text: string, source: string}
     */
    public static function answer(string $question, array $snapshot, array $history = []): array
    {
        $key = config('zenvory.ai.key');

        if (is_string($key) && trim($key) !== '') {
            $text = self::viaClaude(trim($key), $question, $snapshot, $history);
            if ($text !== null) {
                return ['text' => $text, 'source' => 'claude'];
            }
        }

        return ['text' => self::viaAnalyst($question, $snapshot), 'source' => 'analyst'];
    }

    /* ---- optional upgrade: Claude, grounded in the same snapshot ---- */

    /** The reply text, or null when anything at all went wrong. */
    private static function viaClaude(string $key, string $question, array $snapshot, array $history): ?string
    {
        try {
            $client = new Client(apiKey: $key);

            $turns = [];
            foreach (array_slice($history, -self::HISTORY_TURNS) as $m) {
                $content = trim((string) ($m['content'] ?? ''));
                if ($content === '') {
                    continue;
                }
                $turns[] = [
                    'role' => ($m['role'] ?? '') === 'assistant' ? 'assistant' : 'user',
                    'content' => $content,
                ];
            }

            // Slicing a long thread can leave an assistant turn first, which the
            // API rejects — a conversation has to open on the seller's side.
            while ($turns !== [] && $turns[0]['role'] === 'assistant') {
                array_shift($turns);
            }

            $turns[] = ['role' => 'user', 'content' => $question];

            $message = $client->messages->create(
                model: self::model(),
                maxTokens: self::MAX_TOKENS,
                outputConfig: ['effort' => self::EFFORT],
                system: self::systemPrompt($snapshot),
                messages: $turns,
            );

            $text = '';
            foreach ($message->content as $block) {
                if ($block->type === 'text') {
                    $text .= $block->text;
                }
            }

            // A refusal, or a reply that spent its whole budget before writing
            // anything, both land here as empty text — treat them as a failure
            // so the seller gets the analyst's answer instead of a blank bubble.
            $text = trim($text);

            return $text === '' ? null : $text;
        } catch (Throwable $e) {
            // Never a 500: the feature is defined to work without the API.
            Log::warning('AI manager fell back to the built-in analyst: ' . $e->getMessage());

            return null;
        }
    }

    private static function model(): string
    {
        $model = config('zenvory.ai.model');

        return (is_string($model) && trim($model) !== '') ? trim($model) : self::MODEL_FALLBACK;
    }

    /** The snapshot is the model's entire world; the prompt says so explicitly. */
    private static function systemPrompt(array $snapshot): string
    {
        // JSON_INVALID_UTF8_SUBSTITUTE: product names arrive from seller CSVs and
        // are not guaranteed to be valid UTF-8. Without it a single bad byte in
        // one SKU name makes json_encode return false, and the prompt would ship
        // an empty SNAPSHOT — an answer with nothing under it.
        $json = json_encode(
            $snapshot,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );

        return <<<PROMPT
        You are the AI manager inside Zenvory, an inventory and profit tracker for Indian marketplace sellers (Meesho, Flipkart, Amazon, Myntra, Ajio). You speak to the seller who owns this business.

        Answer ONLY from the JSON snapshot below. It is the complete set of facts you have.

        Rules:
        - Never invent or estimate a number, SKU code, product name or date that is not in the snapshot.
        - Name real SKUs and quote real figures whenever the question is about products.
        - All money is Indian rupees. Write amounts as ₹1,23,456 with the Indian digit grouping, and mark losses with a minus sign.
        - The snapshot covers the last {$snapshot['period']['days']} days ({$snapshot['period']['from']} to {$snapshot['period']['to']}). Say so when the period matters.
        - Orders counted in "estimated_orders" have not been settled yet, so their profit is a projection. Mention that when you quote profit.
        - If the snapshot does not contain what was asked, say plainly that you cannot see it, and point at the closest thing you can see.
        - Reply in plain text: no markdown, no headings, no tables, no internal or system XML tags. Short paragraphs, or lines starting with a dash for lists.
        - Be direct and specific. Lead with the answer, then the numbers behind it. Stay under 150 words.

        SNAPSHOT:
        {$json}
        PROMPT;
    }

    /* ---- primary path: the built-in analyst ---- */

    /**
     * A deterministic responder over the snapshot. Keyword-matched, so it is
     * predictable and testable — and it never needs a network call.
     */
    private static function viaAnalyst(string $question, array $snapshot): string
    {
        $q = mb_strtolower($question);

        $has = static function (array $words) use ($q): bool {
            foreach ($words as $w) {
                if (str_contains($q, $w)) {
                    return true;
                }
            }

            return false;
        };

        // Order matters: "which SKUs are losing me money" contains "money", so
        // the loss question has to be tested before the profit question.
        if ($has(['losing', 'lose', 'loss', 'unprofitable', 'bleeding', 'leak', 'worst', 'negative'])) {
            return self::answerLosers($snapshot);
        }
        if ($has(['best', 'winner', 'top ', 'most profitable', 'performing'])) {
            return self::answerWinners($snapshot);
        }
        if ($has(['restock', 'reorder', 'stock', 'inventory', 'buy more', 'run out'])) {
            return self::answerRestock($snapshot);
        }
        if ($has(['return', 'rto', 'refund', 'coming back'])) {
            return self::answerReturns($snapshot);
        }
        if ($has(['claim', 'recover', 'missing', 'compensat'])) {
            return self::answerClaims($snapshot);
        }
        if ($has(['attention', 'priority', 'focus', 'urgent', 'today', 'fix', 'problem', 'wrong', 'do next', 'worry'])) {
            return self::answerAttention($snapshot);
        }
        if ($has(['profit', 'earning', 'margin', 'money', 'made', 'revenue', 'sales', 'settle', 'how am i', 'performance'])) {
            return self::answerProfit($snapshot);
        }

        return self::answerSummary($snapshot);
    }

    private static function answerLosers(array $s): string
    {
        $days = $s['period']['days'];
        $losers = array_values(array_filter($s['worst_skus'], static fn ($x) => $x['profit'] < 0));

        if ($losers === []) {
            if ($s['worst_skus'] === []) {
                return "No orders in the last {$days} days, so there is nothing to lose money on yet. Import an order report and I can tell you which SKUs are worth keeping.";
            }

            $thin = $s['worst_skus'][0];
            $lines = "Nothing is losing money over the last {$days} days — every SKU with orders came out positive.\n";
            $lines .= 'The thinnest is ' . self::skuLabel($thin) . ' at ' . self::inr($thin['profit'])
                . ' across ' . self::plural($thin['orders'], 'order') . '.';

            return $lines;
        }

        $bleed = 0.0;
        foreach ($losers as $l) {
            $bleed += $l['profit'];
        }

        // The total is quoted as a positive amount — "lost −₹1,148" reads as a gain.
        $out = self::plural(count($losers), 'SKU') . ' lost money in the last ' . $days . ' days, '
            . self::inr(abs($bleed)) . " in total:\n";

        foreach ($losers as $l) {
            $out .= '- ' . self::skuLabel($l) . ': ' . self::inr($l['profit'])
                . ' on ' . self::plural($l['orders'], 'order')
                . ', ' . self::pct($l['return_rate']) . " returns\n";
        }

        $worst = $losers[0];
        $out .= 'Start with ' . self::skuLabel($worst) . ' — it is the deepest hole. '
            . ($worst['return_rate'] >= 20
                ? 'Its return rate is what is eating it, so check sizing and photos before reordering.'
                : 'Its returns look normal, so the leak is in cost price, fees or packaging.');

        return $out;
    }

    private static function answerWinners(array $s): string
    {
        $days = $s['period']['days'];
        $winners = array_values(array_filter($s['best_skus'], static fn ($x) => $x['profit'] > 0));

        if ($winners === []) {
            return "No SKU turned a profit in the last {$days} days. Total net profit is "
                . self::inr($s['totals']['profit']) . ' across ' . self::plural($s['totals']['orders'], 'order')
                . '. Ask me which SKUs are losing money and I will name them.';
        }

        $out = "Your best SKUs over the last {$days} days:\n";
        foreach ($winners as $w) {
            $out .= '- ' . self::skuLabel($w) . ': ' . self::inr($w['profit'])
                . ' profit on ' . self::plural($w['orders'], 'order')
                . ($w['margin_pct'] === null ? '' : ', ' . self::pct($w['margin_pct']) . ' margin') . "\n";
        }

        $top = $winners[0];
        $out .= self::skuLabel($top) . ' carries the most — keep it in stock before anything else.';

        return $out;
    }

    private static function answerRestock(array $s): string
    {
        $items = $s['low_stock']['items'];
        $count = $s['low_stock']['count'];

        if ($items === []) {
            $out = 'Nothing is at or below its reorder point right now.';
            if ($s['best_skus'] !== []) {
                $top = $s['best_skus'][0];
                $out .= ' The SKU to keep an eye on is ' . self::skuLabel($top) . ' — it moved '
                    . self::plural($top['units'], 'unit') . ' in the last ' . $s['period']['days'] . ' days.';
            }

            return $out;
        }

        $out = self::plural($count, 'SKU') . ' ' . ($count === 1 ? 'is' : 'are')
            . " at or below the reorder point. Fastest movers first:\n";

        foreach ($items as $i) {
            $out .= '- ' . self::skuLabel($i) . ': ' . self::plural($i['stock_qty'], 'unit')
                . ' left, reorder point ' . $i['reorder_point']
                . ', sold ' . $i['sold_30d'] . ' in the last ' . $s['period']['days'] . " days\n";
        }

        if ($count > count($items)) {
            $out .= 'And ' . ($count - count($items)) . " more below the line — the full list is on Inventory.\n";
        }

        $out .= 'Restock ' . self::skuLabel($items[0]) . ' first: it is the one selling fastest against the least cover.';

        return $out;
    }

    private static function answerReturns(array $s): string
    {
        $t = $s['totals'];
        $days = $s['period']['days'];
        $backCount = $t['returns'] + $t['rto'];

        if ($t['orders'] === 0) {
            return "No orders in the last {$days} days, so there is no return trend to read yet.";
        }

        $out = 'Return rate is ' . self::pct($t['return_rate']) . " over the last {$days} days — "
            . self::plural($backCount, 'order') . ' came back out of ' . self::plural($t['orders'], 'order')
            . ' (' . $t['returns'] . ' returns, ' . $t['rto'] . " RTO).\n";

        $worstReturner = self::worstByReturnRate($s);
        if ($worstReturner !== null) {
            $out .= self::skuLabel($worstReturner) . ' is the worst of the SKUs I can see at '
                . self::pct($worstReturner['return_rate']) . ' on '
                . self::plural($worstReturner['orders'], 'order') . ".\n";
        }

        $open = $s['returns_open'];
        if ($open['missing'] > 0 || $open['in_transit'] > 0) {
            $out .= self::plural($open['in_transit'], 'return') . ' still in transit and '
                . self::plural($open['missing'], 'return') . ' marked missing.';
            if ($open['missing'] > 0) {
                $out .= ' File claims on the missing ones before the window closes.';
            }
        } else {
            $out .= 'Nothing is stuck in transit or missing right now.';
        }

        return $out;
    }

    private static function answerClaims(array $s): string
    {
        $c = $s['claims'];
        $open = $s['returns_open'];

        if ($c['open'] === 0 && $c['at_stake'] <= 0) {
            $out = 'No claims are open. ' . self::inr($c['recovered']) . ' has been recovered so far.';
            if ($open['missing'] > 0) {
                $out .= ' But ' . self::plural($open['missing'], 'return')
                    . ' are marked missing — each one is a claim you have not raised yet.';
            }

            return $out;
        }

        $out = self::plural($c['open'], 'claim') . ' open with ' . self::inr($c['at_stake'])
            . ' at stake, and ' . self::inr($c['recovered']) . " recovered to date.\n";

        if ($open['missing'] > 0) {
            $out .= self::plural($open['missing'], 'return')
                . " are still marked missing — those are the next claims to file.\n";
        }

        $out .= 'Chase the ones nearest their deadline first; a claim past its window is money gone.';

        return $out;
    }

    private static function answerAttention(array $s): string
    {
        $t = $s['totals'];
        $lines = [];

        $losers = array_values(array_filter($s['worst_skus'], static fn ($x) => $x['profit'] < 0));
        if ($losers !== []) {
            $bleed = 0.0;
            foreach ($losers as $l) {
                $bleed += $l['profit'];
            }
            $lines[] = '- ' . self::plural(count($losers), 'SKU') . ' lost ' . self::inr(abs($bleed))
                . ', worst is ' . self::skuLabel($losers[0]);
        }
        if ($s['low_stock']['count'] > 0) {
            $lines[] = '- ' . self::plural($s['low_stock']['count'], 'SKU')
                . ' at or below the reorder point'
                . ($s['low_stock']['items'] !== [] ? ', starting with ' . self::skuLabel($s['low_stock']['items'][0]) : '');
        }
        if ($s['claims']['open'] > 0) {
            $lines[] = '- ' . self::plural($s['claims']['open'], 'claim') . ' open, '
                . self::inr($s['claims']['at_stake']) . ' at stake';
        }
        if ($s['returns_open']['missing'] > 0) {
            $lines[] = '- ' . self::plural($s['returns_open']['missing'], 'return')
                . ' marked missing and not yet claimed';
        }
        if ($s['pending_settlement']['orders'] > 0) {
            $lines[] = '- ' . self::plural($s['pending_settlement']['orders'], 'order') . ' worth '
                . self::inr($s['pending_settlement']['gross']) . ' still awaiting settlement';
        }

        if ($lines === []) {
            return 'Nothing needs your attention right now. Last ' . $s['period']['days'] . ' days: '
                . self::plural($t['orders'], 'order') . ', ' . self::inr($t['profit'])
                . ' net profit, ' . self::pct($t['return_rate']) . ' returns, no low stock and no open claims.';
        }

        return "Here is what I would deal with, in order:\n" . implode("\n", $lines);
    }

    private static function answerProfit(array $s): string
    {
        $t = $s['totals'];
        $days = $s['period']['days'];

        if ($t['orders'] === 0) {
            return "No orders in the last {$days} days, so there is no profit to report. Import an order report and I will break it down.";
        }

        $out = 'Last ' . $days . ' days: ' . self::inr($t['profit']) . ' net profit on '
            . self::plural($t['orders'], 'order') . '.' . "\n"
            . self::inr($t['gross']) . ' gross, ' . self::inr($t['settlement']) . ' settled. '
            . 'Marketplace fees took ' . self::inr($t['fees']) . ', product cost ' . self::inr($t['cogs'])
            . ' and packaging ' . self::inr($t['packaging']) . '.';

        if ($t['recovered'] > 0) {
            $out .= ' Claims put ' . self::inr($t['recovered']) . ' back.';
        }

        $out .= "\n" . 'Return rate is ' . self::pct($t['return_rate']) . '.';

        if ($t['estimated_orders'] > 0) {
            $out .= ' ' . self::plural($t['estimated_orders'], 'order')
                . ' have not settled yet, so part of that profit is still an estimate.';
        }

        return $out;
    }

    private static function answerSummary(array $s): string
    {
        $t = $s['totals'];
        $out = 'Here is where you stand over the last ' . $s['period']['days'] . " days:\n"
            . '- ' . self::plural($t['orders'], 'order') . ', ' . self::inr($t['settlement'])
            . ' settled, ' . self::inr($t['profit']) . " net profit\n"
            . '- ' . self::pct($t['return_rate']) . " return rate\n";

        if ($s['best_skus'] !== []) {
            $out .= '- Best SKU: ' . self::skuLabel($s['best_skus'][0]) . ' at '
                . self::inr($s['best_skus'][0]['profit']) . " profit\n";
        }
        if ($s['low_stock']['count'] > 0) {
            $out .= '- ' . self::plural($s['low_stock']['count'], 'SKU') . " at or below the reorder point\n";
        }
        if ($s['claims']['open'] > 0) {
            $out .= '- ' . self::plural($s['claims']['open'], 'claim') . ' open, '
                . self::inr($s['claims']['at_stake']) . " at stake\n";
        }

        $out .= 'Ask me which SKUs are losing money, what to restock, how returns are trending, or what needs attention.';

        return $out;
    }

    /* ---- small formatting helpers, shared by every analyst branch ---- */

    /** The highest-return-rate SKU the snapshot can see, ignoring one-off orders. */
    private static function worstByReturnRate(array $s): ?array
    {
        $rows = array_merge($s['best_skus'], $s['worst_skus']);
        $worst = null;

        foreach ($rows as $r) {
            if ($r['orders'] < 3 || $r['return_rate'] <= 0) {
                continue;
            }
            if ($worst === null || $r['return_rate'] > $worst['return_rate']) {
                $worst = $r;
            }
        }

        return $worst;
    }

    /** "SKU123 (Cotton kurta)" — the name only when it adds something. */
    private static function skuLabel(array $row): string
    {
        $sku = trim((string) ($row['sku'] ?? ''));
        $name = trim((string) ($row['name'] ?? ''));

        if ($sku === '') {
            return $name !== '' ? $name : 'an unmapped SKU';
        }

        return $name !== '' && $name !== $sku ? "{$sku} ({$name})" : $sku;
    }

    /**
     * Rupees with Indian digit grouping, matching the client's inr() helper:
     * whole rupees above a thousand, paise below it, a true minus on losses.
     */
    private static function inr($n): string
    {
        $v = is_numeric($n) ? (float) $n : 0.0;
        $abs = abs($v);

        $fixed = number_format($abs, $abs >= 1000 ? 0 : 2, '.', '');
        [$int, $frac] = array_pad(explode('.', $fixed), 2, '');

        // 12,34,567 rather than 1,234,567: the last three digits, then pairs.
        if (strlen($int) > 3) {
            $last3 = substr($int, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($int, 0, -3));
            $int = $rest . ',' . $last3;
        }

        return ($v < 0 ? '−₹' : '₹') . $int . ($frac !== '' ? '.' . $frac : '');
    }

    private static function pct($n): string
    {
        return number_format(is_numeric($n) ? (float) $n : 0.0, 1) . '%';
    }

    private static function plural(int $n, string $noun): string
    {
        return $n . ' ' . $noun . ($n === 1 ? '' : 's');
    }
}

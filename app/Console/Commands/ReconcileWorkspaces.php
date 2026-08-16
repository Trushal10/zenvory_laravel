<?php

namespace App\Console\Commands;

use App\Services\ReconcileService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Scheduled counterpart to POST /alerts/scan.
 *
 * ReconcileService only ever ran when someone pressed the scan button or
 * committed an import, which left the deadline-sensitive alerts — claim_window
 * and settlement_pending — depending on a human happening to look. This walks
 * every set-up workspace so the cron raises them on its own.
 */
class ReconcileWorkspaces extends Command
{
    protected $signature = 'zenvory:reconcile
                            {--workspace= : Scan only this workspace id}';

    protected $description = 'Run the reconciliation pass across workspaces and raise alerts';

    public function handle(): int
    {
        $only = $this->option('workspace');

        /* Workspaces that have not finished the setup wizard have no products,
           orders or thresholds worth scanning, and every module route still
           answers 403 SETUP_REQUIRED for them. Scanning them would only burn
           queries. An explicit --workspace bypasses the filter so a half-set-up
           workspace can still be inspected by hand. */
        $workspaces = $only
            ? DB::select('SELECT * FROM workspaces WHERE id = ?', [$only])
            : DB::select('SELECT * FROM workspaces WHERE setup_completed = 1');

        if (!$workspaces) {
            $this->warn($only ? "No workspace matched {$only}." : 'No set-up workspaces to scan.');

            return self::SUCCESS;
        }

        $totals = ['missingReturns' => 0, 'settlementPending' => 0, 'lossSkus' => 0, 'lowStock' => 0];
        $failed = 0;

        foreach ($workspaces as $ws) {
            try {
                $results = ReconcileService::run($ws);

                foreach ($results as $key => $n) {
                    $totals[$key] += $n;
                }

                $this->line("  {$ws->id}  {$ws->name}: " . json_encode($results));
            } catch (Throwable $e) {
                /* One workspace's bad data must not abort the run. The cron
                   fires once a day, so letting this bubble would leave every
                   workspace after it in the list unscanned until tomorrow —
                   and the failure would be silent to everyone but cron's
                   stderr. Log it, count it, keep going. */
                $failed++;
                Log::error("zenvory:reconcile failed for workspace {$ws->id}", ['exception' => $e]);
                $this->error("  {$ws->id}: {$e->getMessage()}");
            }
        }

        $this->info(sprintf(
            'Scanned %d of %d workspace(s) — %d missing returns, %d pending settlements, %d loss SKUs, %d low stock.',
            count($workspaces) - $failed,
            count($workspaces),
            $totals['missingReturns'],
            $totals['settlementPending'],
            $totals['lossSkus'],
            $totals['lowStock'],
        ));

        /* A non-zero exit makes the failure visible in the cron mail/log rather
           than looking like a clean run that happened to alert nothing. */
        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}

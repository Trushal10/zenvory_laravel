<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/* Daily is the right cadence: every window ReconcileService measures is
   day-granular (expected_date < today, delivered more than settle_wait_days
   ago, the trailing 30 days for loss SKUs), so a second run inside the same
   day re-derives the same facts and every alert it raises is swallowed by
   uq_alerts_ws_dedupe.

   The app runs on UTC and ReconcileService dates everything with gmdate(), so
   this time is UTC too — 02:00 here is 07:30 IST, i.e. the seller finds the
   morning's alerts already waiting rather than watching them appear mid-day.

   withoutOverlapping() guards the case where one workspace's scan runs long
   enough to still be going when the next day's fires; the two would race on
   the returns in_transit -> missing update. */
Schedule::command('zenvory:reconcile')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/reconcile.log'));

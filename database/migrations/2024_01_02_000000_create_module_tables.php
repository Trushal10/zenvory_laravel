<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The module tables: tasks, bank payouts, catalogs (+ variants), SKU mappings
 * and the AI manager's threads.
 *
 * Applied the same way the base schema is — database/schema/zenvory_modules.sql
 * verbatim through DB::unprepared() — because these tables carry the same
 * decisions the fluent builder cannot express: per-column COLLATE utf8mb4_bin on
 * every identity column (sku_mappings.marketplace_sku, catalog_variants.sku,
 * bank_payouts.reference), and composite unique keys the upserts depend on.
 *
 * Every statement in the file is CREATE TABLE IF NOT EXISTS, so this is safe to
 * re-run and a no-op on a database that already has them.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('schema/zenvory_modules.sql')));
    }

    /**
     * Deliberately empty of DROPs, exactly as the base schema migration is.
     *
     * These tables hold the seller's own work — their task list, their logged
     * bank credits, the SKU mappings that give historical orders their cost
     * price. `migrate:rollback` dropping them would be an unrecoverable loss
     * triggered by a routine command. Drop them by hand if that is genuinely
     * what is wanted.
     */
    public function down(): void
    {
        // intentionally left blank — see the note above
    }
};

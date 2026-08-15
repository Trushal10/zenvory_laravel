<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Zenvory schema.
 *
 * This deliberately applies database/schema/zenvory.sql verbatim rather than
 * rebuilding the tables through Schema::create(). The file is the schema the
 * Express build shipped, and it encodes decisions the fluent builder cannot
 * express and that the application's correctness depends on:
 *
 *   * per-column COLLATE utf8mb4_bin on the identity and secret columns
 *     (products.sku, orders.sub_order_id, users.invite_token, alerts.dedupe_key
 *     and friends). The table default utf8mb4_unicode_ci is case- AND
 *     accent-insensitive; under it two case-variant SKUs collide on their
 *     unique key and the importer resolves an order line to the wrong product.
 *   * stock_movements.seq, an AUTO_INCREMENT column that is NOT the primary key
 *     and exists only to break created_at ties in insertion order.
 *   * `read` as a column name on alerts, which is a MySQL reserved word.
 *
 * Every statement in the file is CREATE TABLE IF NOT EXISTS, so this is safe to
 * run against the existing `zenvory` database — the demo workspace, its 748
 * orders and every stock movement survive untouched. Migrating is a no-op on a
 * database that already has the tables, and creates them from scratch on one
 * that does not.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('schema/zenvory.sql')));
    }

    /**
     * Deliberately empty of DROPs.
     *
     * These tables hold the seller's ledger. `migrate:rollback` reaching in and
     * dropping orders, returns, claims and the stock movement history would be
     * an unrecoverable loss triggered by a routine command, so this migration is
     * one-way by design. Drop the database by hand if that is genuinely what is
     * wanted.
     */
    public function down(): void
    {
        // intentionally left blank — see the note above
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Additive migrations, ported from connection.js's migrateWorkspaces() and
 * migrateColumns().
 *
 * The schema file is applied with CREATE TABLE IF NOT EXISTS, which does nothing
 * to a table that already exists — so a database seeded before the business-setup
 * feature would never gain its columns, and one created before the collations
 * were tightened would silently keep the loose ones. Both passes below check
 * information_schema first, which makes them idempotent and a no-op on every run
 * after the first.
 *
 * Nothing is ever dropped or narrowed: existing rows have to survive, and _bin is
 * a stricter uniqueness rule than _ci, so an index that was valid before stays
 * valid.
 */
return new class extends Migration
{
    /** Columns the business-setup wizard introduced. */
    private const WORKSPACE_ADDITIONS = [
        ['city', 'VARCHAR(96) NULL'],
        ['state', 'VARCHAR(96) NULL'],
        ['setup_completed', 'TINYINT(1) NOT NULL DEFAULT 0'],
        ['setup_step', 'INT NOT NULL DEFAULT 0'],
        ['completed_at', 'DATETIME NULL'],
        ['marketplaces', 'VARCHAR(255) NULL'],
        ['est_fee_rate', 'DOUBLE NOT NULL DEFAULT 0.22'],
    ];

    /**
     * [table, column, expected COLUMN_TYPE, expected COLLATION_NAME, definition]
     *
     * Two classes of change, both restoring behaviour the original SQLite build
     * had: utf8mb4_bin on identity and secret columns, and wider free text so a
     * long marketplace title cannot abort an import under STRICT_TRANS_TABLES.
     */
    private const COLUMN_MIGRATIONS = [
        ['users', 'invite_token', 'varchar(64)', 'utf8mb4_bin', 'VARCHAR(64) COLLATE utf8mb4_bin NULL'],
        ['users', 'reset_token', 'varchar(64)', 'utf8mb4_bin', 'VARCHAR(64) COLLATE utf8mb4_bin NULL'],
        ['products', 'sku', 'varchar(128)', 'utf8mb4_bin', 'VARCHAR(128) COLLATE utf8mb4_bin NOT NULL'],
        ['products', 'name', 'varchar(512)', 'utf8mb4_unicode_ci', 'VARCHAR(512) COLLATE utf8mb4_unicode_ci NOT NULL'],
        ['orders', 'sub_order_id', 'varchar(128)', 'utf8mb4_bin', 'VARCHAR(128) COLLATE utf8mb4_bin NOT NULL'],
        ['orders', 'sku', 'varchar(128)', 'utf8mb4_bin', 'VARCHAR(128) COLLATE utf8mb4_bin NOT NULL'],
        ['orders', 'product_name', 'text', 'utf8mb4_unicode_ci', 'TEXT COLLATE utf8mb4_unicode_ci NULL'],
        ['returns', 'sub_order_id', 'varchar(128)', 'utf8mb4_bin', 'VARCHAR(128) COLLATE utf8mb4_bin NOT NULL'],
        ['returns', 'sku', 'varchar(128)', 'utf8mb4_bin', 'VARCHAR(128) COLLATE utf8mb4_bin NULL'],
        ['returns', 'reason', 'text', 'utf8mb4_unicode_ci', 'TEXT COLLATE utf8mb4_unicode_ci NULL'],
        ['alerts', 'dedupe_key', 'varchar(191)', 'utf8mb4_bin', 'VARCHAR(191) COLLATE utf8mb4_bin NULL'],
    ];

    public function up(): void
    {
        $schema = DB::getDatabaseName();

        $this->migrateWorkspaces($schema);
        $this->migrateColumns($schema);
    }

    private function migrateWorkspaces(string $schema): void
    {
        $rows = DB::select(
            "SELECT COLUMN_NAME AS col FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'workspaces'",
            [$schema]
        );

        $present = array_map(static fn ($r) => strtolower($r->col), $rows);
        $addedSetupFlag = false;

        foreach (self::WORKSPACE_ADDITIONS as [$column, $definition]) {
            if (in_array($column, $present, true)) {
                continue;
            }
            DB::statement("ALTER TABLE workspaces ADD COLUMN `{$column}` {$definition}");
            if ($column === 'setup_completed') {
                $addedSetupFlag = true;
            }
        }

        /* Every workspace that already existed when the flag was introduced
           predates the wizard, so it counts as set up. Without this the seeded
           demo workspace would hit the gate on its very first request. This runs
           only in the migration that adds the column, so a genuinely new signup
           that has not finished the wizard is never marked complete by a later
           run. */
        if ($addedSetupFlag) {
            DB::statement(
                'UPDATE workspaces
                    SET setup_completed = 1,
                        setup_step = 3,
                        completed_at = COALESCE(completed_at, created_at)
                  WHERE created_at <= NOW()'
            );
        }
    }

    private function migrateColumns(string $schema): void
    {
        $rows = DB::select(
            'SELECT TABLE_NAME AS t, COLUMN_NAME AS c, COLUMN_TYPE AS type, COLLATION_NAME AS coll
               FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ?',
            [$schema]
        );

        $current = [];
        foreach ($rows as $r) {
            $current[strtolower($r->t) . '.' . strtolower($r->c)] = $r;
        }

        foreach (self::COLUMN_MIGRATIONS as [$table, $column, $type, $collation, $definition]) {
            $have = $current["{$table}.{$column}"] ?? null;
            if (!$have) {
                continue; // table/column not created yet — the schema file just made it correctly
            }
            if (strtolower((string) $have->type) === $type && $have->coll === $collation) {
                continue;
            }
            DB::statement("ALTER TABLE `{$table}` MODIFY COLUMN `{$column}` {$definition}");
        }
    }

    public function down(): void
    {
        // one-way, like the schema migration it follows
    }
};

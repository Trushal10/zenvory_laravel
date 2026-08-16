<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The marketing tables: leads (the /contact enquiry form) and guide_subscribers
 * (the guides list on /guides).
 *
 * Applied the way the other two schema migrations are — the .sql file verbatim
 * through DB::unprepared() — because it carries the same decisions the fluent
 * builder cannot express: the per-column COLLATE utf8mb4_bin on the subscriber
 * email that its UNIQUE key depends on, and the composite indexes the triage
 * queries read.
 *
 * Every statement in the file is CREATE TABLE IF NOT EXISTS, so this is safe to
 * re-run and a no-op on a database that already has them.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('schema/zenvory_leads.sql')));
    }

    /**
     * Empty of DROPs, exactly as the two migrations before it are.
     *
     * These rows are people who asked to be contacted. `migrate:rollback`
     * discarding an unanswered enquiry — or silently re-subscribing somebody who
     * had unsubscribed, because the record of their leaving went with the table
     * — is an unrecoverable loss triggered by a routine command. Drop them by
     * hand if that is genuinely what is wanted.
     */
    public function down(): void
    {
        // intentionally left blank — see the note above
    }
};

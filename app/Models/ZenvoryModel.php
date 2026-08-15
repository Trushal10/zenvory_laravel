<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Shared base for every Zenvory table.
 *
 * The three settings below are not preferences — they are what the existing
 * database requires, and getting any of them wrong corrupts data that the old
 * Express build wrote:
 *
 *   $incrementing = false / $keyType = 'string'
 *       Ids are application-generated strings from Helpers::uid() ("ord_x7Kq…"),
 *       never AUTO_INCREMENT. Left on, Eloquent would cast every id to int and
 *       every lookup would resolve to 0.
 *
 *   $timestamps = false
 *       created_at defaults to CURRENT_TIMESTAMP in the schema and updated_at is
 *       written explicitly by the services with Helpers::now(), exactly as the
 *       Node code did. Letting Eloquent manage them would stamp updated_at on
 *       rows the app deliberately leaves untouched and would write local time
 *       instead of the UTC the whole ledger is keyed to.
 */
abstract class ZenvoryModel extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = [];
}

<?php

namespace App\Models;

use App\Support\Helpers;

/**
 * An enquiry from the public /contact form.
 *
 * The only row in this database with no workspace_id: it is written before the
 * person has an account, by an unauthenticated endpoint, and it is read by
 * whoever is answering enquiries — never by the seller's own app.
 *
 * `marketplaces` is stored comma-separated, the same shape
 * workspaces.marketplaces uses, so it reads back through the same
 * Helpers::splitCsvList().
 */
class Lead extends ZenvoryModel
{
    protected $table = 'leads';

    /**
     * Nothing to cast: every column is text, and the timestamps stay as the
     * flat 'YYYY-MM-DD HH:MM:SS' strings the rest of the app uses rather than
     * being serialised to ISO-8601 with an offset.
     */
    protected $casts = [];

    /** The marketplaces the seller ticked, as an array. */
    public function marketplaceList(): array
    {
        return Helpers::splitCsvList($this->marketplaces);
    }
}

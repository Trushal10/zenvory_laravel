<?php

namespace App\Models;

class Upload extends ZenvoryModel
{
    protected $table = 'uploads';

    protected $casts = [
        'rows_total' => 'integer',
        'rows_imported' => 'integer',
        'rows_updated' => 'integer',
        'rows_failed' => 'integer',
    ];
}

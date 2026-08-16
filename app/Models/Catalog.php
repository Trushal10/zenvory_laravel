<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Catalog extends ZenvoryModel
{
    protected $table = 'catalogs';

    protected $casts = [
        'price' => 'float',
        'image_count' => 'integer',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'workspace_id');
    }

    /**
     * Variants are cascade-deleted by the FK, so nothing here has to clean up
     * after a destroyed catalog — the relation exists for reads.
     */
    public function variants(): HasMany
    {
        return $this->hasMany(CatalogVariant::class, 'catalog_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Workspace extends ZenvoryModel
{
    protected $table = 'workspaces';

    protected $casts = [
        'sku_limit' => 'integer',
        'setup_completed' => 'integer',
        'setup_step' => 'integer',
        'est_fee_rate' => 'float',
        'low_stock_default' => 'integer',
        'return_window_days' => 'integer',
        'claim_window_days' => 'integer',
        'settle_wait_days' => 'integer',
        'cover_days_target' => 'integer',
    ];

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'workspace_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'workspace_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'workspace_id');
    }

    /** The plan row this workspace is on, falling back to Free. */
    public function planInfo(): array
    {
        $plans = config('zenvory.plans');

        return $plans[$this->plan] ?? $plans['free'];
    }
}

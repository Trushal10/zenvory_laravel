<?php

/*
|--------------------------------------------------------------------------
| Zenvory domain configuration
|--------------------------------------------------------------------------
|
| A direct port of the Express build's src/config.js. The plan table, the
| marketplace list and the role -> permission matrix are the same values the
| Node server enforced, so a database seeded under the old stack keeps every
| limit and every permission decision it had.
|
*/

return [

    /* JWT. jsonwebtoken signed HS256 with { sub, ws, role } and expiresIn '7d';
       Support\Jwt reproduces that payload exactly, so a token minted by the old
       server still verifies here and vice versa. */
    'jwt' => [
        'secret' => env('JWT_SECRET', 'dev-secret-change-me'),
        'expiry' => env('JWT_EXPIRY', '7d'),
    ],

    'plans' => [
        'free' => ['label' => 'Free', 'skuLimit' => 30, 'price' => 0, 'seats' => 2],
        'growth' => ['label' => 'Growth', 'skuLimit' => 500, 'price' => 499, 'seats' => 5],
        'scale' => ['label' => 'Scale', 'skuLimit' => 5000, 'price' => 999, 'seats' => 15],
        'enterprise' => ['label' => 'Enterprise', 'skuLimit' => 100000, 'price' => 2499, 'seats' => 100],
    ],

    /* Places a seller can tick during business setup. Only the slug is stored,
       in workspaces.marketplaces as a comma-separated string; the labels live
       here so the server and the setup wizard cannot drift apart. */
    'marketplaces' => [
        ['slug' => 'meesho', 'label' => 'Meesho'],
        ['slug' => 'flipkart', 'label' => 'Flipkart'],
        ['slug' => 'amazon', 'label' => 'Amazon'],
        ['slug' => 'myntra', 'label' => 'Myntra'],
        ['slug' => 'ajio', 'label' => 'Ajio'],
        ['slug' => 'own_website', 'label' => 'Own website'],
        ['slug' => 'other', 'label' => 'Other'],
    ],

    /* Role -> permission matrix. Enforced server-side, mirrored in the client
       for UI gating only — a forged client still gets 403. */
    'permissions' => [
        'owner' => ['view', 'import_data', 'manage_products', 'adjust_stock', 'manage_orders', 'manage_returns', 'manage_claims', 'manage_jobworks', 'export_reports', 'manage_team', 'manage_settings', 'manage_billing'],
        'admin' => ['view', 'import_data', 'manage_products', 'adjust_stock', 'manage_orders', 'manage_returns', 'manage_claims', 'manage_jobworks', 'export_reports', 'manage_team', 'manage_settings'],
        'manager' => ['view', 'import_data', 'manage_products', 'adjust_stock', 'manage_orders', 'manage_returns', 'manage_claims', 'manage_jobworks', 'export_reports'],
        'staff' => ['view', 'adjust_stock', 'manage_returns', 'manage_claims'],
        'viewer' => ['view'],
    ],
];
